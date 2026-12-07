<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AuditLogFilterRequest;
use App\Models\ActivityLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AuditLogController extends Controller
{
    public function index(AuditLogFilterRequest $request): InertiaResponse
    {
        $filters = $request->validated();
        $admin = $request->user('admin');

        $logs = $this->filteredLogs($filters)
            ->with('actor:id,first_name,middle_name,last_name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ActivityLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'actor_type' => $log->actor_type,
                'actor_name' => $log->actor === null
                    ? null
                    : Str::squish($log->actor->name),
                'subject_type' => $log->subject_type === null
                    ? null
                    : Str::afterLast($log->subject_type, '\\'),
                'subject_id' => $log->subject_id,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'metadata' => $log->metadata,
                'occurred_at' => $log->occurred_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/audit/index', [
            'logs' => $logs,
            'filters' => [
                'search' => (string) ($filters['search'] ?? ''),
                'module' => (string) ($filters['module'] ?? ''),
                'actor_type' => (string) ($filters['actor_type'] ?? ''),
                'from' => (string) ($filters['from'] ?? ''),
                'to' => (string) ($filters['to'] ?? ''),
            ],
            'canExport' => $admin?->can('audit.export') ?? false,
        ]);
    }

    public function export(AuditLogFilterRequest $request): StreamedResponse
    {
        $query = $this->filteredLogs($request->validated())
            ->leftJoin('users as actors', 'activity_logs.actor_id', '=', 'actors.id')
            ->select([
                'activity_logs.id',
                'activity_logs.actor_type',
                'activity_logs.action',
                'activity_logs.subject_type',
                'activity_logs.subject_id',
                'activity_logs.old_values',
                'activity_logs.new_values',
                'activity_logs.metadata',
                'activity_logs.occurred_at',
                'actors.first_name as actor_first_name',
                'actors.middle_name as actor_middle_name',
                'actors.last_name as actor_last_name',
            ])
            ->orderByDesc('activity_logs.occurred_at')
            ->orderByDesc('activity_logs.id');

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException('Unable to open the audit export stream.');
            }

            try {
                if (fwrite($output, "\xEF\xBB\xBF") === false) {
                    throw new RuntimeException('Unable to write the audit export header.');
                }

                if (fputcsv($output, [
                    'Occurred at',
                    'Actor type',
                    'Actor',
                    'Action',
                    'Subject type',
                    'Subject ID',
                    'Old values',
                    'New values',
                    'Metadata',
                ], ',', '"', '') === false) {
                    throw new RuntimeException('Unable to write the audit export headings.');
                }

                foreach ($query->cursor() as $log) {
                    if (fputcsv($output, [
                        $this->csvCell($log->occurred_at),
                        $this->csvCell($log->actor_type),
                        $this->csvCell(trim(implode(' ', array_filter([
                            $log->actor_first_name,
                            $log->actor_middle_name,
                            $log->actor_last_name,
                        ], fn (mixed $name): bool => is_string($name) && $name !== '')))),
                        $this->csvCell($log->action),
                        $this->csvCell($log->subject_type),
                        $this->csvCell($log->subject_id),
                        $this->jsonCell(is_array($log->old_values) ? $log->old_values : null),
                        $this->jsonCell(is_array($log->new_values) ? $log->new_values : null),
                        $this->jsonCell(is_array($log->metadata) ? $log->metadata : null),
                    ], ',', '"', '') === false) {
                        throw new RuntimeException('Unable to write an audit export row.');
                    }
                }
            } finally {
                if (! fclose($output)) {
                    throw new RuntimeException('Unable to close the audit export stream.');
                }
            }
        }, 'audit-logs-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ActivityLog>
     */
    private function filteredLogs(array $filters): Builder
    {
        $query = ActivityLog::query();
        $module = $filters['module'] ?? null;
        $actorType = $filters['actor_type'] ?? null;
        $search = $filters['search'] ?? null;
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        if (is_string($module) && $module !== '') {
            $query->forModule($module);
        }

        if (is_string($actorType) && $actorType !== '') {
            $query->where('actor_type', $actorType);
        }

        if (is_string($search) && $search !== '') {
            $search = trim($search);
            $like = '%'.$search.'%';

            $query->where(function (Builder $query) use ($search, $like): void {
                $query->where('action', 'like', $like)
                    ->orWhere('subject_type', 'like', $like)
                    ->orWhere('subject_id', 'like', $like)
                    ->orWhere('actor_id', $search)
                    ->orWhereHas('actor', function (Builder $actorQuery) use ($like): void {
                        $actorQuery
                            ->where('first_name', 'like', $like)
                            ->orWhere('middle_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        if (is_string($from) && $from !== '') {
            $query->where('occurred_at', '>=', CarbonImmutable::parse($from)->startOfDay());
        }

        if (is_string($to) && $to !== '') {
            $query->where('occurred_at', '<', CarbonImmutable::parse($to)->addDay()->startOfDay());
        }

        return $query;
    }

    private function csvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $cell = (string) $value;

        if (preg_match('/\A[\x00-\x20]*[=+\-@]/', $cell) === 1) {
            return "'".$cell;
        }

        return $cell;
    }

    /**
     * @param  array<string, mixed>|null  $value
     */
    private function jsonCell(?array $value): string
    {
        return $value === null
            ? ''
            : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
