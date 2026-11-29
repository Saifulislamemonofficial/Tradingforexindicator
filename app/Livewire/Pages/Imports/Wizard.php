<?php

namespace App\Livewire\Pages\Imports;

use App\Models\BrokerSyncRun;
use App\Models\TradingAccount;
use App\Services\Sync\CsvImportOptions;
use App\Services\Sync\CsvRowResult;
use App\Services\Sync\CsvTradeImporter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * CSV import wizard: upload → map columns → preview with validation and
 * duplicate detection → import → report. Nothing is saved before the final
 * step; the file is kept privately under the user's folder until then.
 */
#[Layout('components.layouts.app')]
#[Title('Import trades')]
class Wizard extends Component
{
    use WithFileUploads;

    public const PREVIEW_LIMIT = 200;

    #[Locked]
    public string $step = 'upload';

    public string $account = '';

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public string $utcOffset = '0';

    #[Locked]
    public string $storedPath = '';

    #[Locked]
    public string $originalName = '';

    public int $headerRow = 0;

    /** @var array<string, string> field => column index ('' = not in file) */
    public array $mapping = [];

    public string $dateFormat = 'auto';

    public bool $decimalComma = false;

    public string $show = 'all';

    #[Locked]
    public ?string $runId = null;

    /** @var array<string, array<int, list<string|null>>> per-request cache of parsed files */
    private array $rowCache = [];

    public function mount(): void
    {
        $this->authorize('viewAny', TradingAccount::class);
        $first = TradingAccount::query()->with('broker')->orderBy('name')->first();
        $this->account = (string) request()->query('account', $first?->public_id ?? '');
        $this->updatedAccount();
    }

    public function updatedAccount(): void
    {
        $account = $this->findAccount(false);
        if ($account) {
            $this->utcOffset = (string) (config("tradepilot.brokers.{$account->broker->slug}.server_utc_offset") ?? 0);
        }
    }

    public function readFile(CsvTradeImporter $importer): void
    {
        $this->validate([
            'account' => ['required', 'string'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'utcOffset' => ['required', 'integer', 'between:-12,14'],
        ], ['file.mimes' => 'Upload a .csv file.']);
        $account = $this->findAccount();
        $this->authorize('update', $account);

        $this->discardFile();
        $this->originalName = Str::limit($this->file->getClientOriginalName(), 200, '');
        $this->storedPath = $this->file->storeAs(self::directory(), Str::ulid().'.csv', 'local');
        $this->reset('file');

        $rows = $this->rows($importer);
        if ($rows === []) {
            $this->discardFile();
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }

        $detected = $importer->detect($rows);
        $this->headerRow = $detected['header_row'];
        $this->mapping = array_map(fn ($c) => $c === null ? '' : (string) $c, $detected['mapping']);

        // Re-use the mapping from the last import with the same header layout.
        $remembered = session('csv_mappings.'.$this->layoutKey($rows));
        if (is_array($remembered)) {
            $this->headerRow = (int) $remembered['header_row'];
            $this->mapping = array_merge($this->mapping, $remembered['mapping']);
            $this->dateFormat = $remembered['date_format'] ?? 'auto';
            $this->decimalComma = (bool) ($remembered['decimal_comma'] ?? false);
        }

        $this->step = 'map';
    }

    public function updatedHeaderRow(CsvTradeImporter $importer): void
    {
        $rows = $this->rows($importer);
        if (! isset($rows[$this->headerRow])) {
            $this->headerRow = (int) array_key_first($rows);
        }
        $this->mapping = array_map(fn ($c) => (string) $c, array_merge(
            array_fill_keys(array_keys(CsvTradeImporter::LABELS), ''),
            $importer->mappingFor($rows[$this->headerRow] ?? []),
        ));
    }

    public function preview(CsvTradeImporter $importer): void
    {
        $this->validateMapping($importer);
        session()->put('csv_mappings.'.$this->layoutKey($this->rows($importer)), [
            'header_row' => $this->headerRow,
            'mapping' => $this->mapping,
            'date_format' => $this->dateFormat,
            'decimal_comma' => $this->decimalComma,
        ]);
        $this->show = 'all';
        $this->step = 'preview';
    }

    public function backToMapping(): void
    {
        $this->step = $this->storedPath !== '' ? 'map' : 'upload';
    }

    public function import(CsvTradeImporter $importer): void
    {
        abort_unless($this->step === 'preview', 400);
        $account = $this->findAccount();
        $this->authorize('update', $account);
        $this->validateMapping($importer);

        $run = $importer->importRows($account, $this->rows($importer), $this->options(), $this->originalName);
        $this->discardFile();
        $this->runId = $run->public_id;
        $this->step = 'done';
    }

    public function startOver(): void
    {
        $this->discardFile();
        $this->reset('step', 'file', 'storedPath', 'originalName', 'headerRow', 'mapping', 'dateFormat', 'decimalComma', 'show', 'runId');
    }

    public function render(CsvTradeImporter $importer)
    {
        $data = [
            'accounts' => TradingAccount::query()->with('broker')->orderBy('name')->get(),
            'labels' => CsvTradeImporter::LABELS,
            'required' => CsvTradeImporter::WIZARD_REQUIRED,
            'dateFormats' => CsvImportOptions::DATE_FORMATS,
            'selectedAccount' => $this->findAccount(false),
        ];

        if (in_array($this->step, ['map', 'preview'], true)) {
            $rows = $this->rows($importer);
            $header = $rows[$this->headerRow] ?? [];
            $width = max(array_map('count', array_slice($rows, 0, 50)) ?: [0]);
            $data['columns'] = collect(range(0, max(0, $width - 1)))->mapWithKeys(fn (int $i) => [
                $i => self::columnLetter($i).' · '.(trim((string) ($header[$i] ?? '')) ?: 'column '.($i + 1)),
            ])->all();
            $data['headerChoices'] = collect(array_slice($rows, 0, 40, true))->map(fn ($cells) => Str::limit(implode(' | ', array_filter(array_map('trim', array_map('strval', $cells)))), 80))->all();
            $data['sample'] = array_slice($rows, $this->headerRow + 1, 3);
            $data['header'] = $header;
        }

        if ($this->step === 'preview' && ($account = $this->findAccount(false))) {
            $analysis = $importer->analyse($account, $this->rows($importer), $this->options());
            $data['analysis'] = $analysis;
            $data['visible'] = collect($analysis['rows'])
                ->when($this->show !== 'all', fn ($c) => $c->filter(fn (CsvRowResult $r) => $r->status === $this->show))
                ->take(self::PREVIEW_LIMIT)->values();
        }

        if ($this->step === 'done' && $this->runId) {
            $data['run'] = BrokerSyncRun::query()->where('public_id', $this->runId)->firstOrFail();
        }

        return view('livewire.pages.imports.wizard', $data);
    }

    private function options(): CsvImportOptions
    {
        return new CsvImportOptions(
            headerRow: $this->headerRow,
            mapping: array_map(fn ($c) => $c === '' ? null : (int) $c, $this->mapping),
            utcOffsetSeconds: (int) $this->utcOffset * 3600,
            dateFormat: array_key_exists($this->dateFormat, CsvImportOptions::DATE_FORMATS) ? $this->dateFormat : 'auto',
            decimalComma: $this->decimalComma,
        );
    }

    private function validateMapping(CsvTradeImporter $importer): void
    {
        $this->validate([
            'utcOffset' => ['required', 'integer', 'between:-12,14'],
            'dateFormat' => ['required', 'in:'.implode(',', array_keys(CsvImportOptions::DATE_FORMATS))],
            'mapping' => ['array'],
            'mapping.*' => ['nullable', 'regex:/^\d{0,3}$/'],
        ]);

        $errors = [];
        foreach (CsvTradeImporter::WIZARD_REQUIRED as $field) {
            if (($this->mapping[$field] ?? '') === '') {
                $errors["mapping.{$field}"] = 'Choose the column for '.mb_strtolower(CsvTradeImporter::LABELS[$field]).'.';
            }
        }
        $used = array_filter($this->mapping, fn ($c) => $c !== '');
        foreach (array_diff_assoc($used, array_unique($used)) as $field => $col) {
            $errors["mapping.{$field}"] = 'This column is already used for another field.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @return array<int, list<string|null>>
     */
    private function rows(CsvTradeImporter $importer): array
    {
        if ($this->storedPath === '' || ! str_starts_with($this->storedPath, self::directory().'/') || ! Storage::disk('local')->exists($this->storedPath)) {
            $this->step = 'upload';

            return [];
        }

        return $this->rowCache[$this->storedPath] ??= $importer->read(Storage::disk('local')->path($this->storedPath));
    }

    private function layoutKey(array $rows): string
    {
        return md5(implode('|', array_map(fn ($c) => mb_strtolower(trim((string) $c)), $rows[$this->headerRow] ?? [])));
    }

    private function findAccount(bool $fail = true): ?TradingAccount
    {
        $query = TradingAccount::query()->with('broker')->where('public_id', $this->account);

        return $fail ? $query->firstOrFail() : $query->first();
    }

    private function discardFile(): void
    {
        if ($this->storedPath !== '' && str_starts_with($this->storedPath, self::directory().'/')) {
            Storage::disk('local')->delete($this->storedPath);
        }
        $this->storedPath = '';
    }

    public static function directory(): string
    {
        return 'users/'.Auth::id().'/imports';
    }

    public static function columnLetter(int $index): string
    {
        $letter = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letter = chr(65 + ($n - 1) % 26).$letter;
        }

        return $letter;
    }
}
