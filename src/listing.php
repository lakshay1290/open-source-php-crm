<?php
declare(strict_types=1);

/** SQL identifiers and expressions are defined here, never supplied by a request. */
function listingSpec(string $module): array
{
    return match ($module) {
        'employers' => [
            'from'=>'employers r', 'select'=>'r.id, r.company_name, r.industry, r.contact_person, r.company_mobile, r.city', 'search'=>['r.company_name','r.industry','r.contact_person','r.company_email','r.company_mobile','r.city'],
            'status'=>null, 'order'=>'r.id DESC',
        ],
        'leads' => [
            'from'=>'leads r', 'select'=>'r.id, r.candidate_name, r.contact_no, r.profile_applied, r.location, r.lead_status', 'search'=>['r.candidate_name','r.contact_no','r.email','r.profile_applied','r.location'],
            'status'=>'lead_status', 'order'=>'r.id DESC',
        ],
        'requirements' => [
            'from'=>'requirements r JOIN employers e ON e.id=r.employer_id', 'select'=>'r.id, r.requirement_title, r.employer_id, r.location, r.total_vacancies, r.status, e.company_name AS employer_name',
            'search'=>['r.requirement_title','e.company_name','r.location','r.salary_range'],
            'status'=>'status', 'order'=>'r.id DESC',
        ],
        'follow_ups' => [
            'from'=>'follow_ups r LEFT JOIN leads l ON l.id=r.lead_id LEFT JOIN employers e ON e.id=r.employer_id',
            'select'=>'r.id, r.lead_id, r.employer_id, r.followup_type, r.scheduled_at, r.status, l.candidate_name AS lead_name, e.company_name AS employer_name',
            'search'=>['l.candidate_name','e.company_name','r.followup_type'],
            'status'=>'status', 'order'=>'r.scheduled_at ASC, r.id DESC',
        ],
        default => throw new InvalidArgumentException('Unknown module.'),
    };
}

function listFilters(string $module, array $input): array
{
    $spec = listingSpec($module);
    $q = is_string($input['q'] ?? null) ? trim($input['q']) : '';
    if (strlen($q) > 255 || !preg_match('//u', $q)) $q = '';
    $status = is_string($input['status'] ?? null) ? $input['status'] : '';
    $choices = $spec['status'] === null ? [] : catalog()[$module]['fields'][$spec['status']][3];
    if (!array_key_exists($status, $choices)) $status = '';
    $due = $module === 'follow_ups' && is_string($input['due'] ?? null) && in_array($input['due'], ['due','upcoming'], true) ? $input['due'] : '';
    // A time-window view is defined only for pending follow-ups.
    if ($due !== '') $status = 'pending';
    return ['q'=>$q,'status'=>$status,'due'=>$due];
}

function listUrl(string $module, array $filters = [], array $extra = []): string
{
    return '?' . http_build_query(array_merge(['module'=>$module], array_filter($filters, fn($v) => $v !== ''), $extra), '', '&', PHP_QUERY_RFC3986);
}

function listWhere(string $module, array $normalized, ?DateTimeImmutable $clock = null): array
{
    $spec = listingSpec($module);
    $f = listFilters($module, $normalized);
    $conditions = $params = [];
    if ($f['q'] !== '') {
        // Literal substring search: %, _ and quotes carry no wildcard or SQL meaning.
        $conditions[] = '(' . implode(' OR ', array_map(fn($field) => "instr(lower(COALESCE($field, '')), lower(?)) > 0", $spec['search'])) . ')';
        $params = array_fill(0, count($spec['search']), $f['q']);
    }
    if ($f['status'] !== '') {
        $conditions[] = 'r.' . $spec['status'] . ' = ?';
        $params[] = $f['status'];
    }
    if ($f['due'] !== '') {
        $now = ($clock ?? new DateTimeImmutable('now', crmTimeZone()))->setTimezone(crmTimeZone());
        $conditions[] = $f['due'] === 'due' ? 'r.scheduled_at <= ?' : 'r.scheduled_at > ? AND r.scheduled_at <= ?';
        $params[] = $now->format('Y-m-d H:i:s');
        if ($f['due'] === 'upcoming') $params[] = $now->modify('+7 days')->format('Y-m-d H:i:s');
    }
    return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
}

function listCount(PDO $db, string $module, array $filters, ?DateTimeImmutable $clock = null): int
{
    [$where,$params] = listWhere($module, $filters, $clock);
    $from = listingSpec($module)['from'];
    return (int)query($db, "SELECT COUNT(*) FROM $from$where", $params)->fetchColumn();
}

function listRecords(PDO $db, string $module, array $filters, int $limit = 50, int $offset = 0, ?DateTimeImmutable $clock = null): array
{
    [$where,$params] = listWhere($module, $filters, $clock);
    $spec = listingSpec($module);
    $limit = max(1, min(5001, $limit));
    $offset = max(0, $offset);
    return query($db, "SELECT {$spec['select']} FROM {$spec['from']}$where ORDER BY {$spec['order']} LIMIT $limit OFFSET $offset", $params)->fetchAll();
}

function recordValue(array $record, array $meta, string $column): string
{
    $value = $record[$column] ?? '';
    $field = $meta['fields'][$column];
    if ($field[1] === 'relation') {
        $value = $record[$column === 'lead_id' ? 'lead_name' : 'employer_name'] ?? '';
    } elseif ($field[1] === 'select') {
        $value = $field[3][$value] ?? $value;
    }
    return (string)$value;
}

/** Prevent cells from being interpreted as spreadsheet formulas. */
function safeCsvCell(string $value): string
{
    // Preserve line breaks within correctly quoted cells, but guard formula prefixes,
    // including prefixes after whitespace/control characters.
    return preg_match('/^(?:[\p{Z}\p{Cc}\x{FEFF}]*[=+@\-＝＋＠－]|[\t\r\n]|\x{FEFF})/u', $value) ? "'" . $value : $value;
}

function writeListCsv($stream, array $meta, array $records): void
{
    fputcsv($stream, array_map(fn($c) => $meta['fields'][$c][0], $meta['columns']), ',', '"', '');
    foreach ($records as $record) {
        fputcsv($stream, array_map(fn($c) => safeCsvCell(recordValue($record, $meta, $c)), $meta['columns']), ',', '"', '');
    }
}

function completePendingFollowup(PDO $db, int $id): bool
{
    return query($db, "UPDATE follow_ups SET status='completed', completed_at=? WHERE id=? AND status='pending'", [nowLocal(), $id])->rowCount() === 1;
}
