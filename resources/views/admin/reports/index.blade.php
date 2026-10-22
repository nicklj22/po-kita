@use('App\Enums\ReportStatus')

<x-layouts::app :title="__('Reports')">
    <div class="w-full max-w-3xl space-y-8">
        <div>
            <flux:heading size="xl" level="1">{{ __('Reports') }}</flux:heading>
            <flux:subheading size="lg">{{ __('Reports from buyers about sellers and batches. Mark a report reviewed once you have checked it, or acted on once you have dealt with the seller.') }}</flux:subheading>
        </div>

        @if (session('status'))
            <flux:callout icon="check-circle" :heading="session('status')" />
        @endif

        @if ($errors->any())
            <flux:callout variant="danger" icon="x-circle" :heading="$errors->first()" />
        @endif

        <nav aria-label="{{ __('Report status') }}" class="flex flex-wrap gap-2">
            @foreach (ReportStatus::cases() as $case)
                <flux:button
                    :variant="$case === $status ? 'primary' : 'ghost'"
                    class="h-11!"
                    :href="route('admin.reports.index', ['status' => $case->value])"
                    :aria-current="$case === $status ? 'page' : null"
                    wire:navigate
                >
                    {{ $case->label() }} ({{ $counts[$case->value] }})
                </flux:button>
            @endforeach
        </nav>

        @if ($reports->isEmpty())
            <flux:callout
                icon="flag"
                :heading="__('No :status reports', ['status' => strtolower($status->label())])"
                :text="$status === ReportStatus::Open ? __('Reports from buyers wait here until you review them.') : __('Reports you mark :status show up here.', ['status' => strtolower($status->label())])"
            />
        @else
            <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($reports as $report)
                    <li class="space-y-3 p-4">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:heading>
                                    <flux:link :href="route('stores.public', $report->store)" class="inline-flex min-h-11 items-center">{{ $report->store->name }}</flux:link>
                                </flux:heading>
                                @if ($report->store->user->suspended_at)
                                    <flux:badge size="sm" color="red">{{ __('Suspended') }}</flux:badge>
                                @endif
                                @if ($report->store->verified_at)
                                    <flux:badge size="sm" color="green" icon="check-badge">{{ __('Verified') }}</flux:badge>
                                @endif
                            </div>
                            @if ($report->batch)
                                <flux:text>
                                    {{ __('Batch:') }}
                                    <flux:link :href="route('batches.public', $report->batch)" class="inline-flex min-h-11 items-center">{{ $report->batch->title }}</flux:link>
                                </flux:text>
                            @endif
                            <flux:text variant="strong" class="whitespace-pre-line">{{ $report->reason }}</flux:text>
                            <flux:text class="break-words">{{ __('From :contact · :date', ['contact' => $report->reporter_contact, 'date' => datetime_wib($report->created_at)]) }}</flux:text>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <flux:button class="h-11!" :href="route('admin.sellers.index', ['search' => $report->store->user->email])" wire:navigate>{{ __('Manage seller') }}</flux:button>

                            @foreach ($report->status->nextStatuses() as $next)
                                <form method="POST" action="{{ route('admin.reports.update', $report) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $next->value }}">
                                    <flux:button type="submit" :variant="$next === ReportStatus::ActedOn ? 'primary' : 'filled'" class="h-11!">
                                        {{ __('Mark :status', ['status' => strtolower($next->label())]) }}
                                    </flux:button>
                                </form>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>

            <x-pager :paginator="$reports" />
        @endif
    </div>
</x-layouts::app>
