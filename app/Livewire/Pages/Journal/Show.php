<?php

namespace App\Livewire\Pages\Journal;

use App\Enums\ScreenshotType;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Services\Trading\TradeJournalService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
#[Title('Trade details')]
class Show extends Component
{
    use WithFileUploads;

    public Trade $trade;

    /** @var array<int, TemporaryUploadedFile> */
    public array $uploads = [];

    public string $uploadType = 'before';

    public string $uploadCaption = '';

    public function mount(Trade $trade): void
    {
        $this->authorize('view', $trade);
        $this->trade = $trade->load('tradingAccount.broker', 'strategy', 'instrument', 'tradingSession');
    }

    /**
     * Adds screenshots to any trade (manual, MT5 or CSV). Plan limits apply.
     */
    public function uploadScreenshots(TradeJournalService $service): void
    {
        $this->authorize('update', $this->trade);
        $this->validate([
            'uploads' => ['required', 'array', 'min:1', 'max:5'],
            'uploads.*' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:'.(TradeScreenshot::MAX_SIZE_BYTES / 1024)],
            'uploadType' => ['required', Rule::enum(ScreenshotType::class)],
            'uploadCaption' => ['nullable', 'string', 'max:255'],
        ], ['uploads.required' => 'Choose at least one image.']);

        $limit = Auth::user()->subscription?->limit('screenshots_per_trade') ?? config('tradepilot.plans.free.limits.screenshots_per_trade');
        if ($limit !== null && $this->trade->screenshots()->count() + count($this->uploads) > $limit) {
            $this->addError('uploads', "Your plan allows {$limit} screenshots per trade.");

            return;
        }

        foreach ($this->uploads as $file) {
            $service->storeScreenshot(Auth::user(), $this->trade, $file, $this->uploadType, $this->uploadCaption);
        }

        $count = count($this->uploads);
        $this->reset('uploads', 'uploadCaption');
        session()->flash('status', $count === 1 ? 'Screenshot added.' : "{$count} screenshots added.");
    }

    public function updateCaption(string $publicId, string $caption): void
    {
        $shot = $this->screenshot($publicId);
        $this->authorize('update', $shot);
        $caption = trim(mb_substr($caption, 0, 255));
        $shot->forceFill(['caption' => $caption === '' ? null : $caption])->save();
    }

    public function deleteScreenshot(string $publicId): void
    {
        $shot = $this->screenshot($publicId);
        $this->authorize('delete', $shot);
        $shot->delete();
    }

    public function delete(TradeJournalService $service): void
    {
        $this->authorize('delete', $this->trade);
        $service->delete($this->trade);

        session()->flash('status', 'Trade deleted.');
        $this->redirectRoute('journal.index', navigate: true);
    }

    private function screenshot(string $publicId): TradeScreenshot
    {
        return TradeScreenshot::query()->where('trade_id', $this->trade->id)->where('public_id', $publicId)->firstOrFail();
    }

    public function render()
    {
        return view('livewire.pages.journal.show', [
            'screenshots' => $this->trade->screenshots()->orderBy('id')->get(),
            'screenshotTypes' => ScreenshotType::cases(),
            'screenshotLimit' => Auth::user()->subscription?->limit('screenshots_per_trade') ?? config('tradepilot.plans.free.limits.screenshots_per_trade'),
        ]);
    }
}
