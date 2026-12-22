@use('App\Enums\ReportStatus')

<x-layouts::app :title="__('Reports')">
    <div class="col-xl-10 vstack gap-5">
        <div>
            <h1>{{ __('Reports') }}</h1>
            <p class="text-body-secondary">{{ __('Reports from buyers about sellers and batches. Mark a report reviewed once you have checked it, or acted on once you have dealt with the seller.') }}</p>
        </div>

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" />
        @endif

        @if ($errors->any())
            <x-notice color="danger" icon="x-circle" :heading="$errors->first()" />
        @endif

        <nav aria-label="{{ __('Report status') }}" class="nav nav-pills nav-pills-sheet gap-1">
            @foreach (ReportStatus::cases() as $case)
                <a href="{{ route('admin.reports.index', ['status' => $case->value]) }}" @class(['nav-link', 'active' => $case === $status]) @if ($case === $status) aria-current="page" @endif>
                    {{ $case->label() }} ({{ $counts[$case->value] }})
                </a>
            @endforeach
        </nav>

        @if ($reports->isEmpty())
            <x-notice
                icon="flag"
                :heading="__('No :status reports', ['status' => strtolower($status->label())])"
                :text="$status === ReportStatus::Open ? __('Reports from buyers wait here until you review them.') : __('Reports you mark :status show up here.', ['status' => strtolower($status->label())])"
            />
        @else
            <ul class="list-group list-group-flush">
                @foreach ($reports as $report)
                    <li class="vstack gap-3 list-group-item">
                        <div class="vstack gap-1">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <p class="fw-bold">
                                    <a href="{{ route('stores.public', $report->store) }}" class="link-tap">{{ $report->store->name }}</a>
                                </p>
                                @if ($report->store->user->suspended_at)
                                    <x-status color="danger">{{ __('Suspended') }}</x-status>
                                @endif
                                @if ($report->store->verified_at)
                                    <x-status color="success"><i class="bi bi-patch-check-fill" aria-hidden="true"></i> {{ __('Verified') }}</x-status>
                                @endif
                            </div>
                            @if ($report->batch)
                                <p class="text-body-secondary">
                                    {{ __('Batch:') }}
                                    <a href="{{ route('batches.public', $report->batch) }}" class="link-tap">{{ $report->batch->title }}</a>
                                </p>
                            @endif
                            <p class="text-pre-line">{{ $report->reason }}</p>
                            <p class="text-body-secondary text-break">{{ __('From :contact · :date', ['contact' => $report->reporter_contact, 'date' => datetime_wib($report->created_at)]) }}</p>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <a href="{{ route('admin.sellers.index', ['search' => $report->store->user->email]) }}" class="btn btn-light">{{ __('Manage seller') }}</a>

                            @foreach ($report->status->nextStatuses() as $next)
                                <form method="POST" action="{{ route('admin.reports.update', $report) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $next->value }}">
                                    <button type="submit" class="btn {{ $next === ReportStatus::ActedOn ? 'btn-primary' : 'btn-light' }}">
                                        {{ __('Mark :status', ['status' => strtolower($next->label())]) }}
                                    </button>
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
