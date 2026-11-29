{{-- Strategy, psychology and journal fields. Shared by the trade form and the review page. --}}
<x-ui.card title="Strategy & psychology" subtitle="How you felt and whether you followed your plan. Used for the psychology statistics." data-psychology-fields>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="space-y-2">
            <x-ui.select label="Strategy" name="form.trading_strategy_id">
                <option value="">No strategy</option>
                @foreach ($strategies as $s)<option value="{{ $s->id }}">{{ $s->name }}{{ $s->is_active ? '' : ' (archived)' }}</option>@endforeach
            </x-ui.select>
            <x-ui.input label="…or create a new strategy" name="form.new_strategy" placeholder="e.g. London Breakout" />
        </div>
        <x-ui.select label="Emotion before entry" name="form.emotion">
            <option value="">Not set</option>
            @foreach ($emotions as $e)<option value="{{ $e }}">{{ ucfirst($e) }}</option>@endforeach
        </x-ui.select>
        <x-ui.select label="Emotion after exit" name="form.emotion_after">
            <option value="">Not set</option>
            @foreach ($emotions as $e)<option value="{{ $e }}">{{ ucfirst($e) }}</option>@endforeach
        </x-ui.select>
        <x-ui.select label="Confidence (1–10)" name="form.confidence">
            <option value="">Not set</option>
            @foreach (range(1, 10) as $c)<option value="{{ $c }}">{{ $c }}{{ $c === 1 ? ' (very low)' : ($c === 10 ? ' (very high)' : '') }}</option>@endforeach
        </x-ui.select>
        <x-ui.select label="Followed the plan?" name="form.followed_plan">
            <option value="">Not answered</option>
            <option value="1">Yes</option>
            <option value="0">No</option>
        </x-ui.select>
        <x-ui.select label="Execution rating" name="form.rating">
            <option value="">Not rated</option>
            @foreach (range(1, 5) as $r)<option value="{{ $r }}">{{ str_repeat('★', $r) }}</option>@endforeach
        </x-ui.select>
    </div>

    <fieldset class="mt-5">
        <legend class="text-sm font-medium text-slate-700 dark:text-slate-200">Mistakes made</legend>
        <div class="mt-2 flex flex-wrap gap-2" data-mistake-tags>
            @foreach ($mistakeOptions as $value => $label)
                <label wire:key="mistake-{{ $value }}" class="inline-flex cursor-pointer items-center gap-2 rounded-full border border-slate-200 px-3 py-1.5 text-sm text-slate-700 has-[:checked]:border-rose-300 has-[:checked]:bg-rose-50 has-[:checked]:text-rose-800 dark:border-white/10 dark:text-slate-300 dark:has-[:checked]:border-rose-500/40 dark:has-[:checked]:bg-rose-500/10 dark:has-[:checked]:text-rose-200">
                    <input type="checkbox" value="{{ $value }}" wire:model="form.mistake_tags" class="size-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500 dark:border-white/20 dark:bg-white/5">
                    {{ $label }}
                </label>
            @endforeach
        </div>
        @error('form.mistake_tags')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
        @error('form.mistake_tags.*')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
    </fieldset>
</x-ui.card>

<x-ui.card title="Journal">
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <x-ui.textarea label="Entry reason" name="form.entry_reason" />
        <x-ui.textarea label="Exit reason" name="form.exit_reason" />
        <x-ui.textarea label="Mistakes (details)" name="form.mistakes" />
        <x-ui.textarea label="Lessons learned" name="form.lessons_learned" />
        <div class="sm:col-span-2"><x-ui.input label="Tags" name="form.tags" placeholder="a-plus-setup, news, trend" hint="Comma separated." /></div>
        <div class="sm:col-span-2"><x-ui.textarea label="Personal notes" name="form.personal_notes" rows="4" /></div>
    </div>
</x-ui.card>
