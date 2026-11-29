<?php

namespace Tests\Feature\ImportExport;

use App\Livewire\Pages\Journal\Show;
use App\Livewire\Pages\Screenshots\Index;
use App\Models\Subscription;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ScreenshotManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Trade $trade;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create(['timezone' => 'UTC']);
        Subscription::factory()->create(['user_id' => $this->user->id]); // Free: 2 per trade
        $account = TradingAccount::factory()->create(['user_id' => $this->user->id]);
        $this->trade = Trade::factory()->create(['user_id' => $this->user->id, 'trading_account_id' => $account->id, 'source' => 'mt5', 'symbol' => 'XAUUSD']);
        $this->actingAs($this->user);
    }

    public function test_screenshots_can_be_added_to_a_synced_trade_with_type_and_caption(): void
    {
        Livewire::test(Show::class, ['trade' => $this->trade])
            ->set('uploads', [UploadedFile::fake()->image('entry.png', 800, 450)])
            ->set('uploadType', 'during')
            ->set('uploadCaption', 'Retest of the breakout')
            ->call('uploadScreenshots')
            ->assertHasNoErrors();

        $shot = TradeScreenshot::query()->firstOrFail();
        $this->assertSame([$this->trade->id, 'during', 'Retest of the breakout', 'image/png'], [$shot->trade_id, $shot->type->value, $shot->caption, $shot->mime_type]);
        Storage::disk('local')->assertExists($shot->path);
        $this->assertStringStartsWith('users/'.$this->user->id.'/screenshots/', $shot->path);
    }

    public function test_plan_limit_is_checked_before_anything_is_stored(): void
    {
        Livewire::test(Show::class, ['trade' => $this->trade])
            ->set('uploads', [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->image('b.png'), UploadedFile::fake()->image('c.png')])
            ->call('uploadScreenshots')
            ->assertHasErrors(['uploads']);

        $this->assertSame(0, TradeScreenshot::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('users'));
    }

    public function test_non_images_and_bad_types_are_rejected(): void
    {
        Livewire::test(Show::class, ['trade' => $this->trade])
            ->set('uploads', [UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')])
            ->set('uploadType', 'sometime')
            ->call('uploadScreenshots')
            ->assertHasErrors(['uploads.0', 'uploadType']);
    }

    private function shot(Trade $trade, array $attributes = []): TradeScreenshot
    {
        $path = 'users/'.$trade->user_id.'/screenshots/'.uniqid().'.png';
        Storage::disk('local')->put($path, UploadedFile::fake()->image('x.png')->getContent());
        $shot = new TradeScreenshot(array_merge([
            'trade_id' => $trade->id, 'type' => 'before', 'disk' => 'local', 'path' => $path,
            'original_name' => 'My Chart.png', 'mime_type' => 'image/png', 'size_bytes' => 2048,
        ], $attributes));
        $shot->user_id = $trade->user_id;
        $shot->save();

        return $shot;
    }

    public function test_library_lists_filters_edits_and_deletes_own_screenshots(): void
    {
        $gold = $this->shot($this->trade);
        $eurTrade = Trade::factory()->create(['user_id' => $this->user->id, 'trading_account_id' => $this->trade->trading_account_id, 'symbol' => 'EURUSD']);
        $eur = $this->shot($eurTrade, ['type' => 'after']);
        $foreignTrade = Trade::factory()->create(['symbol' => 'BTCUSD']);
        $foreign = $this->shot($foreignTrade);

        $this->get('/screenshots')->assertOk()->assertSee('XAUUSD')->assertSee('EURUSD')->assertDontSee('BTCUSD')->assertSee('2 screenshots');

        Livewire::test(Index::class)
            ->set('symbol', 'EURUSD')
            ->assertViewHas('shots', fn ($shots) => $shots->pluck('id')->all() === [$eur->id])
            ->set('symbol', '')->set('type', 'before')
            ->assertViewHas('shots', fn ($shots) => $shots->pluck('id')->all() === [$gold->id])
            ->call('updateCaption', $gold->public_id, '  London open  ')
            ->call('updateType', $gold->public_id, 'after')
            ->call('delete', $eur->public_id);

        $this->assertSame(['London open', 'after'], [$gold->fresh()->caption, $gold->fresh()->type->value]);
        $this->assertNull(TradeScreenshot::query()->find($eur->id));
        Storage::disk('local')->assertMissing($eur->path);

        $this->expectException(ModelNotFoundException::class);
        Livewire::test(Index::class)->call('delete', $foreign->public_id);
    }

    public function test_download_uses_attachment_and_owner_only(): void
    {
        $shot = $this->shot($this->trade);

        $inline = $this->get(route('screenshots.show', $shot))->assertOk();
        $this->assertStringStartsWith('inline', $inline->headers->get('Content-Disposition'));

        $download = $this->get(route('screenshots.show', ['screenshot' => $shot, 'download' => 1]))->assertOk();
        $this->assertSame('attachment; filename=my-chart.png', $download->headers->get('Content-Disposition'));

        $this->actingAs(User::factory()->create())->get(route('screenshots.show', $shot))->assertNotFound();
    }
}
