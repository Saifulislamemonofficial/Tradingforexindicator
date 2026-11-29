<?php

namespace Tests\Feature\Growth;

use App\Livewire\Admin\Feedback as AdminFeedback;
use App\Livewire\Pages\Feedback\Index as FeedbackPage;
use App\Models\FeedbackItem;
use App\Models\FeedbackVote;
use App\Notifications\FeedbackStatusChanged;
use App\Services\Growth\FeedbackService;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

class FeedbackTest extends GrowthTestCase
{
    public function test_submitting_adds_the_authors_vote_and_votes_toggle(): void
    {
        $this->actingAs($this->user);
        Livewire::test(FeedbackPage::class)->set('type', 'feature')->set('title', 'cTrader support')
            ->set('body', 'Please add cTrader account sync.')->call('submit')->assertHasNoErrors();
        $item = FeedbackItem::query()->sole();
        $this->assertSame(1, $item->votes_count);

        $other = $this->customer();
        $this->actingAs($other);
        Livewire::test(FeedbackPage::class)->call('vote', $item->public_id)->call('vote', $item->public_id)->call('vote', $item->public_id);
        $this->assertSame(2, $item->fresh()->votes_count);
        $this->assertSame(2, FeedbackVote::query()->where('feedback_item_id', $item->id)->count());

        $this->assertFalse(app(FeedbackService::class)->toggleVote($item, $other));
        $this->assertSame(1, $item->fresh()->votes_count);
    }

    public function test_admin_status_change_notifies_the_author_once(): void
    {
        Notification::fake();
        $item = app(FeedbackService::class)->submit($this->user, 'feature', 'Dark PDF', 'Dark mode PDF export');

        $this->actingAs($this->user);
        Livewire::test(AdminFeedback::class)->assertNotFound();

        $this->actingAs($this->admin);
        Livewire::test(AdminFeedback::class)->call('edit', $item->id)->set('newStatus', 'planned')->set('response', 'Coming next month.')->call('save')->assertHasNoErrors();
        Livewire::test(AdminFeedback::class)->call('edit', $item->id)->set('newStatus', 'planned')->set('response', 'Still planned.')->call('save');

        $this->assertSame(['planned', 'Still planned.'], [$item->fresh()->status, $item->fresh()->admin_response]);
        Notification::assertSentToTimes($this->user, FeedbackStatusChanged::class, 1);
    }

    public function test_board_lists_items_by_votes(): void
    {
        $service = app(FeedbackService::class);
        $low = $service->submit($this->user, 'feature', 'Low idea', 'x');
        $high = $service->submit($this->user, 'feature', 'High idea', 'y');
        $service->toggleVote($high, $this->customer());

        $this->actingAs($this->user);
        Livewire::test(FeedbackPage::class)->assertSeeInOrder(['High idea', 'Low idea']);
    }
}
