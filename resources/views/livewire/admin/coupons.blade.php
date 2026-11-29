@php $th = 'px-4 py-2 text-left text-xs font-medium text-slate-500 dark:text-slate-400'; $td = 'px-4 py-2 text-sm'; @endphp
<div class="space-y-6">
    <x-ui.page-header title="Coupons" description="Discount codes customers enter on the payment page. The customer pays the discounted amount; you still verify every payment before the plan starts.">
        <x-slot:actions>@unless ($showForm)<x-ui.button wire:click="create" data-new-coupon>New coupon</x-ui.button>@endunless</x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))<x-ui.alert type="success">{{ session('status') }}</x-ui.alert>@endif

    @if ($showForm)
        <x-ui.card :title="$editing ? 'Edit coupon' : 'New coupon'">
            <form wire:submit="save" class="space-y-4" data-coupon-form>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                    <x-ui.input label="Code" name="code" class="uppercase" required />
                    <x-ui.select label="Type" name="type" live>
                        @foreach (\App\Models\Coupon::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </x-ui.select>
                    <x-ui.input :label="$type === 'percent' ? 'Percent off' : 'Amount off'" name="value" inputmode="decimal" required />
                    @if ($type === 'fixed')<x-ui.input label="Currency" name="currency" maxlength="3" />@endif
                </div>
                <x-ui.input label="Description (internal)" name="description" />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <fieldset>
                        <legend class="text-sm font-medium">Plans (none selected = all paid plans)</legend>
                        <div class="mt-2 flex flex-wrap gap-3 text-sm">
                            @foreach ($paidPlans as $p)<label class="flex items-center gap-2"><input type="checkbox" wire:model="plans" value="{{ $p->slug }}" class="rounded border-slate-300 text-brand-600">{{ $p->name }}</label>@endforeach
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend class="text-sm font-medium">Billing periods (none = both)</legend>
                        <div class="mt-2 flex flex-wrap gap-3 text-sm">
                            @foreach (\App\Enums\BillingCycle::cases() as $c)<label class="flex items-center gap-2"><input type="checkbox" wire:model="cycles" value="{{ $c->value }}" class="rounded border-slate-300 text-brand-600">{{ $c->label() }}</label>@endforeach
                        </div>
                    </fieldset>
                </div>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <x-ui.input label="Total uses (empty = no limit)" name="max_redemptions" type="number" min="1" />
                    <x-ui.input label="Uses per customer" name="max_per_user" type="number" min="1" />
                    <x-ui.input label="Starts" name="starts_at" type="date" />
                    <x-ui.input label="Expires" name="expires_at" type="date" />
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-brand-600"> Active</label>
                <div class="flex justify-end gap-2">
                    <x-ui.button variant="ghost" wire:click="cancel">Cancel</x-ui.button>
                    <x-ui.button type="submit">Save coupon</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @endif

    <x-ui.card :padding="false">
        @if ($coupons->isEmpty())
            <div class="p-5"><x-ui.empty-state icon="tag" title="No coupons yet" description="Create a code for a launch offer or a partner." /></div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 dark:divide-white/[0.06]" data-coupon-list>
                    <thead><tr><th class="{{ $th }}">Code</th><th class="{{ $th }}">Discount</th><th class="{{ $th }}">Applies to</th><th class="{{ $th }}">Valid</th><th class="{{ $th }} text-right">Used</th><th class="{{ $th }} text-right">Discount given</th><th class="{{ $th }}"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                        @foreach ($coupons as $c)
                            <tr wire:key="c-{{ $c->id }}">
                                <td class="{{ $td }}"><span class="font-mono font-medium">{{ $c->code }}</span> @unless ($c->is_active)<x-ui.badge>Paused</x-ui.badge>@endunless @if ($c->expires_at?->isPast())<x-ui.badge color="loss">Expired</x-ui.badge>@endif<p class="text-xs text-slate-500">{{ $c->description }}</p></td>
                                <td class="{{ $td }}">{{ $c->label() }}</td>
                                <td class="{{ $td }}">{{ $c->plans ? implode(', ', array_map('ucfirst', $c->plans)) : 'All plans' }} · {{ $c->billing_cycles ? implode(', ', $c->billing_cycles) : 'any period' }}</td>
                                <td class="{{ $td }} whitespace-nowrap">{{ $c->starts_at?->format('d M Y') ?? 'now' }} – {{ $c->expires_at?->format('d M Y') ?? 'no end' }}</td>
                                <td class="{{ $td }} text-right tabular-nums">{{ $c->redeemed_count }}@if ($c->reserved_count) <span class="text-xs text-amber-600">(+{{ $c->reserved_count }} pending)</span>@endif{{ $c->max_redemptions ? ' / '.$c->max_redemptions : '' }}</td>
                                <td class="{{ $td }} text-right tabular-nums">{{ $c->discount_total ? number_format((float) $c->discount_total, 2) : '0.00' }}</td>
                                <td class="{{ $td }} whitespace-nowrap text-right">
                                    <button type="button" wire:click="edit({{ $c->id }})" class="text-xs font-medium text-brand-600 hover:underline dark:text-brand-300">Edit</button>
                                    <button type="button" wire:click="toggle({{ $c->id }})" class="ml-2 text-xs font-medium text-slate-500 hover:underline">{{ $c->is_active ? 'Pause' : 'Activate' }}</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
