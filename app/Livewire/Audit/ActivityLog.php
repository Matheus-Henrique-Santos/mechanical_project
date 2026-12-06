<?php

namespace App\Livewire\Audit;

use App\Audit\Activity;
use App\Audit\AuditContext;
use App\Enums\AuditSubject;
use App\Models\User;
use App\Tenancy\CurrentWorkshop;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The workshop's activity log, newest first, filtered by member, kind of record
 * and period. Owners only; entries of other workshops never match the workshop scope.
 */
class ActivityLog extends Component
{
    use WithPagination;

    public const PER_PAGE = 25;

    /** Days in the period filter are the workshop's local days (timestamps are stored in that zone). */
    public const TIMEZONE = 'America/Sao_Paulo';

    /** Member id, "sistema" for writes without anyone behind them, "cliente" for the customer's link, or empty for everyone. */
    #[Url(as: 'usuario', except: '')]
    public string $member = '';

    #[Url(as: 'tipo', except: '')]
    public string $subject = '';

    #[Url(as: 'de', except: '')]
    public string $from = '';

    #[Url(as: 'ate', except: '')]
    public string $until = '';

    public function mount(): void
    {
        Gate::authorize('view-audit-log');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['member', 'subject', 'from', 'until'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('member', 'subject', 'from', 'until');
        $this->resetPage();
    }

    public function render(CurrentWorkshop $currentWorkshop): View
    {
        Gate::authorize('view-audit-log');

        return view('livewire.audit.activity-log', [
            'activities' => $this->activities(),
            'members' => User::query()->where('workshop_id', $currentWorkshop->id())->orderBy('name')->pluck('name', 'id'),
            'subjects' => AuditSubject::options(),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Activity>
     */
    private function activities(): LengthAwarePaginator
    {
        $subject = AuditSubject::tryFrom($this->subject);
        $from = $this->date($this->from)?->startOfDay();
        $until = $this->date($this->until)?->endOfDay();

        return Activity::query()
            ->when($this->member === 'sistema', fn ($query) => $query->whereNull('user_id')->whereNull('user_name'))
            ->when($this->member === 'cliente', fn ($query) => $query->whereNull('user_id')->where('user_name', AuditContext::CUSTOMER_LINK))
            ->when(ctype_digit($this->member), fn ($query) => $query->where('user_id', (int) $this->member))
            ->when($subject !== null, fn ($query) => $query->where('subject_type', $subject))
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($until !== null, fn ($query) => $query->where('created_at', '<=', $until))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    /** Dates typed in the filter; anything unparseable is ignored rather than failing the page. */
    private function date(string $value): ?Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = Carbon::createFromFormat('!Y-m-d', $value, self::TIMEZONE);

        return $date instanceof Carbon && $date->format('Y-m-d') === $value ? $date : null;
    }
}
