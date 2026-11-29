@php $field = 'mt-1.5 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500 dark:border-white/10 dark:bg-surface-850 dark:text-white'; @endphp

<div class="space-y-6">
    <x-ui.page-header title="Plans" description="Prices apply to new payments. Limits apply to everyone on the plan right away; existing data is never deleted when a limit goes down." />

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3" data-admin-plans>
        @foreach ($plans as $plan)
            <x-ui.card :title="$plan->name" :subtitle="$plan->description" data-plan="{{ $plan->slug }}">
                <x-slot:actions>
                    @unless ($plan->is_active)<x-ui.badge color="amber">Hidden</x-ui.badge>@endunless
                    @if ($editing !== $plan->id)<x-ui.button size="sm" variant="secondary" wire:click="edit({{ $plan->id }})">Edit</x-ui.button>@endif
                </x-slot:actions>

                @if ($editing === $plan->id)
                    <form wire:submit="save" class="space-y-3" data-plan-form>
                        <x-ui.input label="Name" name="name" />
                        <x-ui.input label="Short description" name="description" />
                        <div class="grid grid-cols-3 gap-3">
                            <x-ui.input label="Monthly" name="price_monthly" inputmode="decimal" />
                            <x-ui.input label="Yearly" name="price_yearly" inputmode="decimal" />
                            <x-ui.input label="Currency" name="currency" maxlength="3" class="uppercase" />
                        </div>
                        <fieldset class="space-y-2">
                            <legend class="text-sm font-medium text-slate-700 dark:text-slate-200">Limits</legend>
                            @foreach ($limitLabels as $key => $label)
                                <div class="grid grid-cols-5 items-center gap-2">
                                    <label for="limit-{{ $key }}" class="col-span-2 text-xs text-slate-600 dark:text-slate-300">{{ $label }}</label>
                                    <input id="limit-{{ $key }}" type="number" min="0" wire:model="limits.{{ $key }}" @disabled($unlimited[$key] ?? false) class="col-span-2 {{ $field }} mt-0 disabled:opacity-40">
                                    <label class="flex items-center gap-1 text-xs"><input type="checkbox" wire:model.live="unlimited.{{ $key }}" class="rounded border-slate-300 text-brand-600 dark:border-white/20 dark:bg-white/5"> ∞</label>
                                    @error('limits.'.$key)<p class="col-span-5 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        </fieldset>
                        <x-ui.textarea label="Features (one per line)" name="features" rows="4" />
                        @unless ($plan->isFree())
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-brand-600 dark:border-white/20 dark:bg-white/5"> Available for purchase</label>
                        @endunless
                        @error('is_active')<p class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        <div class="flex justify-end gap-2">
                            <x-ui.button variant="ghost" wire:click="cancel">Cancel</x-ui.button>
                            <x-ui.button type="submit" wire:loading.attr="disabled">Save plan</x-ui.button>
                        </div>
                    </form>
                @else
                    <p class="text-2xl font-semibold"><x-ui.money :amount="$plan->price_monthly" :currency="$plan->currency" /><span class="text-sm font-normal text-slate-500"> / month</span></p>
                    <p class="text-sm text-slate-500 dark:text-slate-400"><x-ui.money :amount="$plan->price_yearly" :currency="$plan->currency" /> / year</p>
                    <dl class="mt-4 space-y-1.5 text-sm">
                        @foreach ($limitLabels as $key => $label)
                            @php $limit = $plan->limit($key); @endphp
                            <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt><dd class="font-medium tabular">{{ $limit === null ? 'Unlimited' : $limit }}</dd></div>
                        @endforeach
                    </dl>
                    @if ($plan->features)
                        <ul class="mt-4 space-y-1 text-sm text-slate-600 dark:text-slate-300">
                            @foreach ($plan->features as $f)<li class="flex gap-2"><x-ui.icon name="check-circle" class="mt-0.5 size-4 shrink-0 text-brand-500" />{{ $f }}</li>@endforeach
                        </ul>
                    @endif
                @endif
            </x-ui.card>
        @endforeach
    </div>
</div>
