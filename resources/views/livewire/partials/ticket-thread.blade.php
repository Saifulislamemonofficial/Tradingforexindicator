{{-- Messages of a support ticket. Needs $messages; $staffView shows author names for staff. --}}
<ol class="space-y-4" data-ticket-thread>
    @foreach ($messages as $m)
        <li @class(['flex', 'justify-end' => $m->is_staff !== ($staffView ?? false)])>
            <div @class(['max-w-[85%] rounded-2xl px-4 py-3 text-sm',
                'bg-brand-50 text-slate-800 dark:bg-brand-500/10 dark:text-slate-100' => $m->is_staff,
                'bg-slate-100 text-slate-800 dark:bg-white/5 dark:text-slate-100' => ! $m->is_staff])>
                <p class="mb-1 text-xs font-medium text-slate-500 dark:text-slate-400">
                    {{ $m->is_staff ? (($staffView ?? false) ? ($m->author?->name ?? 'Staff').' (support)' : config('tradepilot.name').' support') : ($m->author?->name ?? 'Customer') }}
                    · {{ $m->created_at->timezone(auth()->user()->timezone)->format('d M Y H:i') }}
                </p>
                <p class="whitespace-pre-line break-words">{{ $m->body }}</p>
            </div>
        </li>
    @endforeach
</ol>
