<?php
declare(strict_types=1);

// The metadata is application-owned; never build table or column names from user input.
function catalog(): array
{
    return [
        'employers' => [
            'title' => 'Employers', 'one' => 'employer',
            'fields' => [
                'company_name' => ['Company name', 'text', true],
                'industry' => ['Industry', 'text'],
                'contact_person' => ['Contact person', 'text'],
                'company_email' => ['Email', 'email'],
                'company_mobile' => ['Phone', 'tel'],
                'city' => ['City', 'text'],
            ],
            'columns' => ['company_name', 'industry', 'contact_person', 'company_mobile', 'city'],
        ],
        'leads' => [
            'title' => 'Candidate leads', 'one' => 'lead',
            'fields' => [
                'candidate_name' => ['Candidate name', 'text', true],
                'contact_no' => ['Phone', 'tel'],
                'email' => ['Email', 'email'],
                'profile_applied' => ['Role / profile', 'text'],
                'location' => ['Location', 'text'],
                'lead_status' => ['Status', 'select', true, ['new'=>'New','contacted'=>'Contacted','qualified'=>'Qualified','converted'=>'Converted','closed'=>'Closed']],
                'remarks' => ['Notes', 'textarea'],
            ],
            'columns' => ['candidate_name', 'contact_no', 'profile_applied', 'location', 'lead_status'],
        ],
        'requirements' => [
            'title' => 'Hiring requirements', 'one' => 'requirement',
            'fields' => [
                'employer_id' => ['Employer', 'relation', true, 'employers'],
                'requirement_title' => ['Job title', 'text', true],
                'location' => ['Hiring location', 'text'],
                'total_vacancies' => ['Vacancies', 'number', true],
                'salary_range' => ['Salary range', 'text'],
                'job_description' => ['Role description', 'textarea'],
                'status' => ['Status', 'select', true, ['open'=>'Open','on_hold'=>'On hold','filled'=>'Filled','closed'=>'Closed']],
            ],
            'columns' => ['requirement_title', 'employer_id', 'location', 'total_vacancies', 'status'],
        ],
        'follow_ups' => [
            'title' => 'Follow-ups', 'one' => 'follow-up',
            'fields' => [
                'lead_id' => ['Candidate lead', 'relation', false, 'leads'],
                'employer_id' => ['Employer', 'relation', false, 'employers'],
                'followup_type' => ['Type', 'select', true, ['call'=>'Call','whatsapp'=>'WhatsApp','email'=>'Email','meeting'=>'Meeting','other'=>'Other']],
                'scheduled_at' => ['Scheduled date and time', 'datetime-local', true],
                'status' => ['Status', 'select', true, ['pending'=>'Pending','completed'=>'Completed','cancelled'=>'Cancelled']],
                'remarks' => ['Notes', 'textarea'],
            ],
            'columns' => ['lead_id', 'employer_id', 'followup_type', 'scheduled_at', 'status'],
        ],
    ];
}

function relationOptions(PDO $db, string $table): array
{
    $name = ['employers' => 'company_name', 'leads' => 'candidate_name'][$table];
    $result = [];
    foreach ($db->query("SELECT id, $name AS label FROM $table ORDER BY $name, id") as $row) {
        $result[$row['id']] = $row['label'];
    }
    return $result;
}

function normalizeRecord(PDO $db, string $table, array $meta): array
{
    $values = [];
    foreach ($meta['fields'] as $name => $field) {
        [$label, $type] = $field;
        $required = $field[2] ?? false;
        $value = stringInput($name, $type === 'textarea' ? 10000 : 255);
        if ($required && $value === '') throw new InvalidArgumentException("$label is required.");
        if ($type === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("Enter a valid $label.");
        }
        if ($type === 'select' && !array_key_exists($value, $field[3])) {
            throw new InvalidArgumentException("Choose a valid $label.");
        }
        if ($type === 'relation') {
            if ($value === '' && !$required) {
                $value = null;
            } else {
                $id = positiveId($value);
                $related = $field[3];
                if (!$id || !query($db, "SELECT id FROM $related WHERE id = ?", [$id])->fetchColumn()) {
                    throw new InvalidArgumentException("Choose an existing $label.");
                }
                $value = $id;
            }
        }
        if ($type === 'number') {
            $value = positiveId($value);
            if (!$value || $value > 100000) throw new InvalidArgumentException("$label must be from 1 to 100000.");
        }
        if ($type === 'datetime-local') {
            $at = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, crmTimeZone());
            if (!$at || $at->format('Y-m-d\TH:i') !== $value) {
                throw new InvalidArgumentException('Choose a valid date and time.');
            }
            $value = $at->format('Y-m-d H:i:s');
        }
        $values[$name] = $value;
    }
    if ($table === 'follow_ups' && (($values['lead_id'] === null) === ($values['employer_id'] === null))) {
        throw new InvalidArgumentException('Choose exactly one candidate lead OR employer.');
    }
    return $values;
}

function saveRecord(PDO $db, string $table, array $meta, int $id): void
{
    $values = normalizeRecord($db, $table, $meta);
    if ($table === 'follow_ups') {
        $previous = $id ? query($db, 'SELECT completed_at FROM follow_ups WHERE id=?', [$id])->fetchColumn() : null;
        $values['completed_at'] = $values['status'] === 'completed' ? ($previous ?: nowLocal()) : null;
    }
    $columns = array_keys($values);
    if ($id) {
        $set = implode(', ', array_map(fn($col) => "$col = ?", $columns));
        query($db, "UPDATE $table SET $set WHERE id = ?", [...array_values($values), $id]);
    } else {
        $names = implode(', ', $columns);
        $marks = implode(', ', array_fill(0, count($columns), '?'));
        query($db, "INSERT INTO $table ($names) VALUES ($marks)", array_values($values));
    }
}
