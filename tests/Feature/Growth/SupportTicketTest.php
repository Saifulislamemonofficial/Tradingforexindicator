<?php

namespace Tests\Feature\Growth;

use App\Livewire\Admin\Support\Show as AdminShow;
use App\Livewire\Pages\Support\Index as SupportIndex;
use App\Livewire\Pages\Support\Show as SupportShow;
use App\Models\SupportTicket;
use App\Notifications\SupportTicketUpdated;
use App\Services\Growth\SupportService;
use App\Services\PlatformSettings;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SupportTicketTest extends GrowthTestCase
{
    public function test_customer_opens_a_ticket_and_staff_are_emailed(): void
    {
        Notification::fake();
        app(PlatformSettings::class)->set('support_email', 'help@tradepilot.test');

        $this->actingAs($this->user);
        Livewire::test(SupportIndex::class)->set('subject', 'Payment not showing')->set('category', 'billing')
            ->set('body', 'I paid with bKash yesterday, reference TRX1.')->call('create')->assertHasNoErrors();

        $ticket = SupportTicket::query()->sole();
        $this->assertSame(['open', 'high', $this->user->id], [$ticket->status, $ticket->priority, $ticket->user_id]);
        $this->assertSame(1, $ticket->messages()->count());
        Notification::assertSentTo(new AnonymousNotifiable, SupportTicketUpdated::class,
            fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'help@tradepilot.test');
    }

    public function test_staff_reply_notifies_the_customer_and_records_first_response(): void
    {
        Notification::fake();
        $ticket = app(SupportService::class)->open($this->user, 'MT5 sync', 'sync', 'My EA says 401.');

        $this->actingAs($this->admin);
        Livewire::test(AdminShow::class, ['ticket' => $ticket->public_id])->set('body', 'Please regenerate the token.')->call('reply')->assertHasNoErrors();

        $ticket->refresh();
        $this->assertSame(['answered', $this->admin->id], [$ticket->status, $ticket->assigned_to]);
        $this->assertNotNull($ticket->first_response_at);
        $this->assertTrue($ticket->messages()->reorder()->latest('id')->first()->is_staff);
        Notification::assertSentTo($this->user, SupportTicketUpdated::class);

        $this->actingAs($this->user);
        Livewire::test(SupportShow::class, ['ticket' => $ticket])->set('body', 'Thanks, works now.')->call('reply')->assertHasNoErrors();
        $this->assertSame('open', $ticket->fresh()->status);
        Livewire::test(SupportShow::class, ['ticket' => $ticket])->call('close');
        $this->assertSame('closed', $ticket->fresh()->status);
    }

    public function test_tickets_are_private_to_their_owner(): void
    {
        $ticket = app(SupportService::class)->open($this->user, 'Private', 'other', 'Secret details');
        $other = $this->customer();

        $this->actingAs($other)->get(route('support.show', $ticket))->assertNotFound();
        $this->actingAs($other)->get(route('support.index'))->assertOk()->assertDontSee('Private');
        $this->actingAs($this->user)->get(route('support.show', $ticket))->assertOk()->assertSee('Secret details');
    }

    public function test_non_admins_cannot_reach_staff_views_or_reply_as_staff(): void
    {
        $ticket = app(SupportService::class)->open($this->user, 'Private', 'other', 'Secret details');

        $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('admin.support.show', $ticket->public_id))->assertNotFound();
        $this->actingAs($this->user);
        Livewire::test(AdminShow::class, ['ticket' => $ticket->public_id])->assertNotFound();

        $this->expectException(HttpException::class);
        app(SupportService::class)->staffReply($ticket, $this->user, 'fake staff');
    }

    public function test_a_customer_can_have_at_most_five_open_tickets(): void
    {
        $support = app(SupportService::class);
        foreach (range(1, 5) as $i) {
            $support->open($this->user, "Ticket $i", 'other', 'Body');
        }
        $this->expectException(ValidationException::class);
        $support->open($this->user, 'Ticket 6', 'other', 'Body');
    }
}
