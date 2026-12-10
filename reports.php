<?php
    // UC-13 Generate Reports (FR-059 to FR-065)
    // Make session information accessible, allowing us to associate
    // data with the logged-in user.
    session_cache_expire(30);
    session_start();
    require_once(__DIR__ . '/include/sessionTimeout.php'); // 30-minute inactivity sign-out (NFR-SEC-005)

    $loggedIn = false;
    $accessLevel = 0;
    $userID = null;
    if (isset($_SESSION['_id'])) {
        $loggedIn = true;
        // 0 = not logged in, 1 = standard user, 2 = manager (Admin), 3 super admin (TBI)
        $accessLevel = $_SESSION['access_level'];
        $userID = $_SESSION['_id'];
    }
    // Reports are admin-only (SRS UC-13 to UC-16)
    if ($accessLevel < 2) {
        header('Location: index.php');
        die();
    }

    require_once('include/input-validation.php');
    require_once('include/output.php');
    require_once('database/dbParticipants.php');
    require_once('database/dbInventoryEvent.php');
    require_once('database/dbItemCounts.php');
    require_once('database/dbItemCategory.php');
    require_once('database/dbParticipantDistributions.php');
    require_once('database/dbPets.php');
    require_once('database/dbFoodReceived.php');

    // Owner of a pet report row, e.g. "Maria Gonzalez (PP00012)"
    function report_pet_owner($row) {
        return trim($row['participant_first_name'] . ' ' . $row['participant_last_name'])
            . ' (' . format_participant_id($row['participant_id']) . ')';
    }

    // Age today, counted up from when it was entered (FR-077)
    function report_pet_age($row) {
        $months = isset($row['age_months']) ? (int) $row['age_months'] : pet_legacy_age_months($row['age_years'] ?? null);
        return pet_months_label(pet_current_age_months($months, $row['age_recorded_date'] ?? null));
    }

    function report_money($value) {
        return $value === null ? '' : '$' . number_format($value, 2);
    }

    // Display report dates in MM/DD/YYYY format.
// Keep database dates in their original YYYY-MM-DD format.
function report_date($value) {
    if ($value === null || $value === '' || $value === 'Total') {
        return $value ?? '';
    }

    $value = (string) $value;
    foreach (array('!Y-m-d', '!Y-m-d H:i:s') as $format) {
        $date = DateTimeImmutable::createFromFormat($format, $value);
        if ($date && $date->format(substr($format, 1)) === $value) {
            return $date->format('m/d/Y');
        }
    }

    // Preserve unexpected values rather than displaying an incorrect date.
    return $value;
}

    // Phone numbers are stored as 10 digits; reports show them as (540) 555-0101
    function report_phone($phone) {
        $phone = (string) $phone;
        if (preg_match('/^[0-9]{10}$/', $phone)) {
            return '(' . substr($phone, 0, 3) . ') ' . substr($phone, 3, 3) . '-' . substr($phone, 6);
        }
        return $phone;
    }

    function report_name($row) {
        return trim($row['first_name'] . ' ' . $row['last_name']);
    }

    function report_participant_name($participant_id) {
        $participant = retrieve_participant($participant_id);

        if (!$participant) {
            return 'Unknown Participant';
        }

        return trim(
            $participant->get_first_name() . ' ' . 
            $participant->get_last_name()
        );
    }

    function report_current_inventory($location = '', $startDate = '', $endDate = '') {

    // Get all inventory events
    $events = get_all_inventoryEvents();

    if (empty($events)) {
        return array();
    }

    // Find the most recent inventory event
    usort($events, function($a, $b) {
        if ($a->getDate() == $b->getDate()) {
            return $b->getId() - $a->getId();
        }

        return strcmp($b->getDate(), $a->getDate());
    });

    $latestEvent = $events[0];

    // Get the current inventory totals for that event/date
    $counts = get_current_counts_by_event($latestEvent->getId());

    $rows = array();

    foreach ($counts as $count) {

        // Get the category information
        $category = retrieve_ItemCategory($count->getItemCategory());

        if (!$category) {
            continue;
        }

        $rows[] = array(
            'category' => $category->getName(),
            'quantity' => $count->getQuantity(),
            'date' => $latestEvent->getDate()
        );
    }

    return $rows;
    
    }

    /*
     * Reports this page can generate. Each one names its columns, which
     * filters it supports ('dates' and/or 'location'), the date its date
     * filter applies to, how to fetch its rows, and how to turn one row into
     * the column values. A filter a report does not support is ignored.
     */
    $reportTypes = array(
        'participant_list' => array(
    'title' => 'Current Participant List',
    'date_label' => 'Registration date',
    'filters' => array('dates', 'location'),
    'columns' => array('ID', 'Name', 'Phone', 'Location', 'Registration Date', 'Status'),
    'fetch' => 'get_participant_report',
    'row' => function ($p) {
        return array(
            format_participant_id($p['id']),
            report_name($p),
            report_phone($p['phone']),
            $p['location'],
            report_date($p['registration_date']),
            $p['status']
        );
    }
),
        'participant_status' => array(
            'title' => 'Participants by Status (Active / Inactive / Expired / DND)',
            'date_label' => 'Registration date',
            'filters' => array('dates', 'location'),
            'columns' => array('ID', 'Name', 'Phone', 'Location', 'Registration Date', 'Status'),
            'fetch' => 'get_participant_status_report',
            'row' => function ($p) {
                return array(format_participant_id($p['id']), report_name($p), report_phone($p['phone']),
                    $p['location'], report_date($p['registration_date']), $p['status']);
            }
        ),
        'flagged' => array(
            'title' => 'Flagged Participants',
            'date_label' => 'Registration date',
            'filters' => array('dates', 'location'),
            'columns' => array('ID', 'Name', 'Phone', 'Location', 'Status', 'Notes'),
            'fetch' => 'get_flagged_participants_report',
            'row' => function ($p) {
                return array(format_participant_id($p['id']), report_name($p), report_phone($p['phone']),
                    $p['location'], $p['status'], (string) $p['notes']);
            }
        ),

        'distribution_history' => array(
            'title' => 'Food Distribution History',
            'date_label' => 'Distribution date',
            'filters' => array('dates', 'location'),
            'columns' => array(
                'Participant',
                'Distribution Date',
                'Location',
                'Pets Served',
                'Dog Food (lbs)',
                'Cat Food (lbs)',
                'Processed By',
                'Notes'
            ),
            'fetch' => 'get_distribution_report',
            'row' => function ($d) {
                return array(
                    report_participant_name($d->get_participant_id()),
                    report_date($d->get_distribution_date()),
                    $d->get_location(),
                    $d->get_pets_served(),
                    $d->get_dog_food_lbs(),
                    $d->get_cat_food_lbs(),
                    $d->get_processed_by_name(),
                    $d->get_notes()
                );
            }
        ),

        // Client request: one row per food distribution across all participants.
        // Reuse the existing UC-14 query; no schema changes are required.
        'all_participant_history' => array(
            'title' => 'All Participant Distribution History',
            'date_label' => 'Distribution date',
            'filters' => array('dates', 'location'),
            'record_noun' => 'distribution',
            'empty_message' => 'No participant food distributions match the selected filters.',
            'note' => 'Each row represents one recorded food distribution. Participants without a recorded distribution are not included.',
            'columns' => array('Participant ID', 'Participant Name', 'Distribution Date', 'Location'),
            'fetch' => function ($location, $startDate, $endDate) {
                return get_distribution_report_rows($location, $startDate, $endDate);
            },
            'row' => function ($d) {
                $name = trim((string) ($d['first_name'] ?? '') . ' ' . (string) ($d['last_name'] ?? ''));
                return array(
                    format_participant_id($d['participant_id']),
                    $name !== '' ? $name : 'Unknown Participant',
                    report_date($d['distribution_date']),
                    (string) $d['location']
                );
            }
        ),

        // UC-14 totals: participants served by month, dogs and cats served,
        // and pounds of dog and cat food
        'distribution_monthly' => array(
            'title' => 'Distribution Totals by Month',
            'date_label' => 'Distribution date',
            'filters' => array('dates', 'location'),
            'has_total_row' => true,
            'record_noun' => 'month',
            'empty_message' => 'No distributions match the selected filters. Participants served: 0, dogs served: 0, cats served: 0, dog food: 0.00 lbs, cat food: 0.00 lbs.',
            'note' => 'Participants are counted once per month; the Total row counts each participant once for the whole period. Dogs and cats are the Active pets registered to each household on the distribution date, counted once per distribution.',
            'columns' => array('Month', 'Participants Served', 'Distributions', 'Dogs Served', 'Cats Served', 'Dog Food (lbs)', 'Cat Food (lbs)'),
            'fetch' => function ($location, $startDate, $endDate) {
                $totals = get_distribution_monthly_totals($location, $startDate, $endDate);
                if (count($totals['months']) == 0) {
                    return array();
                }
                return array_merge($totals['months'], array($totals['total']));
            },
            'row' => function ($m) {
                return array(
                    $m['month'] === 'Total' ? 'Total' : date('F Y', strtotime($m['month'] . '-01')),
                    $m['participants'],
                    $m['distributions'],
                    $m['dogs'],
                    $m['cats'],
                    number_format($m['dog_food_lbs'], 2),
                    number_format($m['cat_food_lbs'], 2)
                );
            }
        ),

        // UC-14 history for one participant
        'participant_history' => array(
            'title' => 'Participant Distribution History',
            'date_label' => 'Distribution date',
            'filters' => array('participant', 'dates', 'location'),
            'needs_participant' => true,
            'has_total_row' => true,
            'record_noun' => 'distribution',
            'empty_message' => 'No distributions match the selected filters for this participant (0 distributions).',
            'note' => 'Dogs and cats are the Active pets registered to the household on the distribution date.',
            'columns' => array('Distribution Date', 'Location', 'Pets Served', 'Dogs', 'Cats', 'Dog Food (lbs)', 'Cat Food (lbs)', 'Processed By', 'Notes'),
            'fetch' => function ($location, $startDate, $endDate, $participantId) {
                $rows = get_distribution_report_rows($location, $startDate, $endDate, $participantId);
                if (count($rows) == 0) {
                    return array();
                }
                $total = array('distribution_date' => 'Total', 'location' => count($rows) . ' distribution' . (count($rows) == 1 ? '' : 's'),
                    'pets_served' => 0, 'dogs' => 0, 'cats' => 0, 'dog_food_lbs' => 0.0, 'cat_food_lbs' => 0.0,
                    'processed_by_name' => '', 'notes' => '');
                foreach ($rows as $row) {
                    foreach (array('pets_served', 'dogs', 'cats', 'dog_food_lbs', 'cat_food_lbs') as $field) {
                        $total[$field] += $row[$field];
                    }
                }
                $rows[] = $total;
                return $rows;
            },
            'row' => function ($d) {
                return array(
                    report_date($d['distribution_date']),
                    $d['location'],
                    (int) $d['pets_served'],
                    (int) $d['dogs'],
                    (int) $d['cats'],
                    number_format((float) $d['dog_food_lbs'], 2),
                    number_format((float) $d['cat_food_lbs'], 2),
                    (string) $d['processed_by_name'],
                    (string) $d['notes']
                );
            }
        ),

        'registered_pets' => array(
            'title' => 'Registered Pets',
            'date_label' => '',
            'filters' => array('location'),
            'columns' => array(
                'Participant',
                'Pet Name',
                'Species',
                'Breed',
                'Age (Years.Months)',
                'Sex',
                'Spayed/Neutered',
                'Rabies',
                'Special Medical Needs',
                'Status'
            ),
            'fetch' => 'get_all_pet_report',
            'row' => function ($pet) {
                return array(
                    report_pet_owner($pet),
                    $pet['name'],
                    $pet['species'],
                    (string) $pet['breed'],
                    report_pet_age($pet),
                    $pet['sex'],
                    $pet['spay_neuter_status'],
                    $pet['rabies_status'],
                    (string) $pet['special_medical_needs'],
                    $pet['status']
                );
            }
        ),

        // Current pets only: a rehomed or deceased pet needs no follow-up
        'snv_status' => array(
            'title' => 'Spay/Neuter & Rabies Status',
            'date_label' => '',
            'filters' => array('location'),
            'columns' => array(
                'Participant',
                'Pet Name',
                'Species',
                'Spayed/Neutered',
                'Rabies',
                'Counseling Provided',
                'Counseling Date'
            ),
            'fetch' => 'get_active_pet_report',
            'row' => function ($pet) {
                return array(
                    report_pet_owner($pet),
                    $pet['name'],
                    $pet['species'],
                    $pet['spay_neuter_status'],
                    $pet['rabies_status'],
                    $pet['counseling_status'],
                    report_date($pet['counseling_date'])
                );
            }
        ),

        // UC-16: Active pets not known to be spayed/neutered (FR-056), with
        // the owner's phone so CHS can offer its free services
        'pets_need_spay_neuter' => array(
            'title' => 'Pets Needing Spay/Neuter',
            'date_label' => '',
            'filters' => array('location'),
            'columns' => array('Participant', 'Phone', 'Location', 'Pet Name', 'Species',
                'Sex', 'Age (Years.Months)', 'Spayed/Neutered', 'Counseling Received'),
            'fetch' => 'get_pets_needing_spay_neuter_report',
            'row' => function ($pet) {
                return array(
                    report_pet_owner($pet),
                    report_phone($pet['participant_phone']),
                    $pet['participant_location'],
                    $pet['name'],
                    $pet['species'],
                    $pet['sex'],
                    report_pet_age($pet),
                    $pet['spay_neuter_status'],
                    $pet['counseling_status']
                );
            }
        ),

        // UC-16: Active pets without a known current rabies vaccination (FR-057)
        'pets_need_rabies' => array(
            'title' => 'Pets Needing Rabies Vaccination',
            'date_label' => '',
            'filters' => array('location'),
            'columns' => array('Participant', 'Phone', 'Location', 'Pet Name', 'Species',
                'Age (Years.Months)', 'Rabies Current', 'Counseling Received'),
            'fetch' => 'get_pets_needing_rabies_report',
            'row' => function ($pet) {
                return array(
                    report_pet_owner($pet),
                    report_phone($pet['participant_phone']),
                    $pet['participant_location'],
                    $pet['name'],
                    $pet['species'],
                    report_pet_age($pet),
                    $pet['rabies_status'],
                    $pet['counseling_status']
                );
            }
        ),

        // UC-17 / UC-14: cost per pound from food received (FR-073). Food
        // received has no location, so only the date filter applies.
        'cost_per_pound' => array(
            'title' => 'Cost per Pound of Food',
            'date_label' => 'Date received / distributed',
            'filters' => array('dates'),
            'columns' => array('Food', 'Pounds Received', 'Total Cost', 'Cost per Pound',
                'Pounds Distributed', 'Estimated Cost of Food Distributed'),
            'fetch' => 'get_cost_per_pound_report',
            'row' => function ($r) {
                $none = 'Cannot be calculated: no food received recorded for this period';
                return array(
                    $r['food'],
                    number_format($r['received_lbs'], 2),
                    report_money($r['cost']),
                    $r['cost_per_lb'] === null ? $none : report_money($r['cost_per_lb']),
                    number_format($r['distributed_lbs'], 2),
                    $r['distributed_cost'] === null ? $none : report_money($r['distributed_cost'])
                );
            }
        )

      /*
        'current_inventory' => array(
            'title' => 'Current Inventory',
            'date_label' => 'Inventory date',
            'columns' => array('Item Category', 'Current Quantity', 'Inventory Date'),
            'fetch' => 'report_current_inventory',
            'row' => function ($item) {
                return array(
                    $item['category'],
                    $item['quantity'],
                    $item['date']
                );
            }
        ) */
    );

    // Sort report rows on the server so the screen, printout, and exports match.
    function report_sort_value($value, $column) {
        $value = trim((string) $value);
        if ($value === '') return array(0, '');

        // Dates are displayed in US format but must sort by actual date.
        if (stripos($column, 'date') !== false) {
            $date = DateTimeImmutable::createFromFormat('!m/d/Y', $value);
            if ($date && $date->format('m/d/Y') === $value) {
                return array(1, $date->getTimestamp());
            }
        }
        if (strcasecmp($column, 'Month') === 0) {
            $date = DateTimeImmutable::createFromFormat('!F Y', $value);
            if ($date && $date->format('F Y') === $value) {
                return array(1, $date->getTimestamp());
            }
        }
        // Numeric columns include pounds, totals, ages, and currency amounts.
        if (preg_match('/(?:lbs|pounds|cost|served|distributions|dogs|cats|pets|age|quantity)/i', $column)) {
            $number = preg_replace('/[$,]/', '', $value);
            if (is_numeric($number)) return array(1, (float) $number);
        }
        if (strcasecmp($column, 'Pounds Received') === 0 || strcasecmp($column, 'Pounds Distributed') === 0) {
            $number = str_replace(',', '', $value);
            if (is_numeric($number)) return array(1, (float) $number);
        }
        return array(2, strtolower($value));
    }

    function report_sort_url($filters, $columnIndex) {
        $params = $filters;
        $params['export'] = '';
        $params['sort_col'] = (string) $columnIndex;
        $params['sort_dir'] = ($filters['sort_col'] === (string) $columnIndex
            && $filters['sort_dir'] === 'asc') ? 'desc' : 'asc';
        return 'reports.php?' . http_build_query($params);
    }

    $exportFormats = array('csv', 'xlsx', 'pdf');
    // Participant locations plus any location a distribution was recorded at
    $locations = array_values(array_unique(array_merge(get_participant_locations(), get_distribution_locations())));
    sort($locations);

    // Filters, kept as text so the form can show back exactly what was entered
    $filters = array();
    foreach (array('report_type', 'start_date', 'end_date', 'location', 'participant_id', 'export', 'sort_col', 'sort_dir') as $field) {
        $filters[$field] = (isset($_GET[$field]) && is_string($_GET[$field])) ? trim($_GET[$field]) : '';
    }

    $submitted = isset($_GET['report_type']);
    $errors = array();
    $report = null;
    $reportParticipant = null;
    $reportParticipantId = 0;
    $rows = array();

    if ($submitted) {
        if (!isset($reportTypes[$filters['report_type']])) {
            $errors[] = 'Choose a report type from the list.';
        }

        $startValid = $filters['start_date'] === '' || validateDate($filters['start_date']);
        $endValid = $filters['end_date'] === '' || validateDate($filters['end_date']);
        if (!$startValid) {
            $errors[] = 'Enter the start date as a valid date.';
        }
        if (!$endValid) {
            $errors[] = 'Enter the end date as a valid date.';
        }
        // Invalid filter range (UC-13 alternate flow)
        if ($startValid && $endValid && $filters['start_date'] !== '' && $filters['end_date'] !== ''
                && $filters['start_date'] > $filters['end_date']) {
            $errors[] = 'The start date must be on or before the end date.';
        }

        if ($filters['location'] !== '' && !valueConstrainedTo($filters['location'], $locations)) {
            $errors[] = 'Choose a location from the list.';
        }

        if ($filters['export'] !== '' && !valueConstrainedTo($filters['export'], $exportFormats)) {
            $errors[] = 'Choose CSV, Excel, or PDF to export.';
        }

        // The single-participant history needs a participant that exists
        if (isset($reportTypes[$filters['report_type']]) && !empty($reportTypes[$filters['report_type']]['needs_participant'])) {
            if ($filters['participant_id'] === '') {
                $errors[] = 'Enter the participant ID for the participant history report.';
            } else if (parse_participant_id($filters['participant_id']) === null) {
                $errors[] = 'Enter the participant ID as shown on their record, for example PP00012.';
            } else {
                $reportParticipantId = parse_participant_id($filters['participant_id']);
                $reportParticipant = retrieve_participant($reportParticipantId);
                if (!$reportParticipant) {
                    $errors[] = 'No participant has ID ' . format_participant_id($reportParticipantId) . '.';
                } else {
                    // Shown and exported in the PP00012 form
                    $filters['participant_id'] = format_participant_id($reportParticipantId);
                }
            }
        } else {
            // Not used by this report, so it isn't shown or carried into exports
            $filters['participant_id'] = '';
        }

        if (count($errors) == 0) {
            $report = $reportTypes[$filters['report_type']];
            // A filter this report does not support is ignored, so a value
            // left over from another report cannot narrow it
            if (!in_array('dates', $report['filters'], true)) {
                $filters['start_date'] = '';
                $filters['end_date'] = '';
            }
            if (!in_array('location', $report['filters'], true)) {
                $filters['location'] = '';
            }
            $fetch = $report['fetch'];
            foreach ($fetch($filters['location'], $filters['start_date'], $filters['end_date'], $reportParticipantId) as $result) {
                $rows[] = $report['row']($result);
            }
            // Only accept column indexes that belong to this report.
            if ($filters['sort_col'] !== '' && ctype_digit($filters['sort_col'])
                    && (int) $filters['sort_col'] < count($report['columns'])) {
                $columnIndex = (int) $filters['sort_col'];
                $direction = $filters['sort_dir'] === 'desc' ? -1 : 1;
                $filters['sort_dir'] = $direction === 1 ? 'asc' : 'desc';
                $columnName = $report['columns'][$columnIndex];
                // Keep the summary row separate, even after sorting.
                $total = null;
                if (!empty($report['has_total_row']) && count($rows) > 0) {
                    $total = array_pop($rows);
                }
                $indexed = array();
                foreach ($rows as $index => $row) {
                    $indexed[] = array('row' => $row, 'index' => $index);
                }
                usort($indexed, function ($a, $b) use ($columnIndex, $columnName, $direction) {
                    $left = report_sort_value($a['row'][$columnIndex], $columnName);
                    $right = report_sort_value($b['row'][$columnIndex], $columnName);
                    // Blank values appear last in either direction.
                    if ($left[0] === 0 || $right[0] === 0) {
                        if ($left[0] !== $right[0]) return $left[0] === 0 ? 1 : -1;
                    }
                    $comparison = $left[0] === $right[0]
                        ? ($left[1] <=> $right[1])
                        : ($left[0] <=> $right[0]);
                    return $comparison === 0 ? $a['index'] <=> $b['index'] : $comparison * $direction;
                });
                $rows = array_column($indexed, 'row');
                if ($total !== null) $rows[] = $total;
            } else {
                $filters['sort_col'] = '';
                $filters['sort_dir'] = '';
            }
        }
    }

    // Lines describing the filters, shown above the report and in the PDF
    // Lines describing the filters, shown above the report and in the PDF
$filterSummary = array();

if ($report !== null && $reportParticipant) {
    $filterSummary[] = 'Participant: ' . trim($reportParticipant->get_first_name() . ' '
        . $reportParticipant->get_last_name()) . ' (' . $reportParticipant->get_display_id() . ')';
}

if ($report !== null && in_array('location', $report['filters'], true)) {
    $filterSummary[] = 'Location: '
        . ($filters['location'] === '' ? 'All locations' : $filters['location']);
}

if ($report !== null && in_array('dates', $report['filters'], true)) {

    if ($filters['start_date'] === '' && $filters['end_date'] === '') {

        $filterSummary[] = $report['date_label'] . ': any';

    } else {

        $filterSummary[] = $report['date_label'] . ': '
            . ($filters['start_date'] === ''
                ? 'any'
                : report_date($filters['start_date'])) . ' '
            . ' to '
            . ($filters['end_date'] === ''
                ? 'any'
                : report_date($filters['end_date']));
    }
}
    $generatedAt = date('m/d/Y g:i A');

    // Reports with totals end in a Total row, which is not a record
    $hasTotalRow = $report !== null && count($rows) > 0 && !empty($report['has_total_row']);
    $recordCount = count($rows) - ($hasTotalRow ? 1 : 0);
    $recordNoun = ($report !== null && isset($report['record_noun'])) ? $report['record_noun'] : 'record';
    $recordLabel = $recordCount . ' ' . $recordNoun . ($recordCount == 1 ? '' : 's');
    $emptyMessage = ($report !== null && isset($report['empty_message'])) ? $report['empty_message'] : 'No records match the selected filters.';

    // Exports are sent as a download instead of the page (FR-063 to FR-065)
    if ($report !== null && $filters['export'] !== '') {
        $filename = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($report['title'])), '-') . '_' . date('Y-m-d');

        if ($filters['export'] === 'csv') {
            // A cell starting with = + - @ would run as a formula in Excel
            $csvCell = function ($value) {
                $value = (string) $value;
                return ($value !== '' && strpos("=+-@\t\r", $value[0]) !== false) ? "'" . $value : $value;
            };
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker so Excel shows accents correctly
            fputcsv($out, $report['columns']);
            foreach ($rows as $row) {
                fputcsv($out, array_map($csvCell, $row));
            }
            fclose($out);
            die();
        }

        if ($filters['export'] === 'xlsx') {
            require_once('vendor/autoload.php');
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Report');
            $sheet->fromArray($report['columns'], null, 'A1');
            $sheet->getStyle('1:1')->getFont()->setBold(true);
            foreach ($rows as $r => $row) {
                foreach (array_values($row) as $c => $value) {
                    // Written as text so nothing in a cell is treated as a formula
                    $sheet->setCellValueExplicit([$c + 1, $r + 2], (string) $value,
                        \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
            foreach (range(1, count($report['columns'])) as $c) {
                $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
            die();
        }

        if ($filters['export'] === 'pdf') {
            require_once('include/dompdf-autoload.php');
            $html = '<html><head><meta charset="utf-8"><style>'
                . 'body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #222; }'
                . 'h1 { font-size: 16px; margin: 0 0 4px 0; color: #2E5E6E; }'
                . 'p { margin: 0 0 2px 0; }'
                . 'table { width: 100%; border-collapse: collapse; margin-top: 10px; }'
                . 'th { background: #2E5E6E; color: #fff; text-align: left; padding: 4px; }'
                . 'td { border-bottom: 1px solid #ccc; padding: 4px; vertical-align: top; }'
                . '</style></head><body>'
                . '<h1>Culpeper Humane Society Pet Pantry: ' . hsc($report['title']) . '</h1>';
            foreach ($filterSummary as $line) {
                $html .= '<p>' . hsc($line) . '</p>';
            }
            $html .= '<p>Generated ' . hsc($generatedAt) . ' &middot; ' . hsc($recordLabel) . '</p>';
            if (isset($report['note'])) {
                $html .= '<p><em>' . hsc($report['note']) . '</em></p>';
            }
            if (count($rows) == 0) {
                $html .= '<p><strong>' . hsc($emptyMessage) . '</strong></p>';
            } else {
                $html .= '<table><thead><tr>';
                foreach ($report['columns'] as $column) {
                    $html .= '<th>' . hsc($column) . '</th>';
                }
                $html .= '</tr></thead><tbody>';
                foreach ($rows as $r => $row) {
                    $html .= ($hasTotalRow && $r == count($rows) - 1) ? '<tr style="font-weight: bold;">' : '<tr>';
                    foreach ($row as $value) {
                        $html .= '<td>' . nl2br(hsc($value)) . '</td>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</tbody></table>';
            }
            $html .= '</body></html>';

            $dompdf = new \Dompdf\Dompdf(array(
                'isRemoteEnabled' => false,
                'defaultFont' => 'DejaVu Sans',
                'tempDir' => sys_get_temp_dir(),
                'fontCache' => sys_get_temp_dir()
            ));
            $dompdf->loadHtml($html);
            $dompdf->setPaper('letter', 'landscape');
            $dompdf->render();
            $dompdf->stream($filename . '.pdf', array('Attachment' => true));
            die();
        }
    }

    // Link to this report with the same filters, for the export buttons
    function report_export_url($filters, $format) {
        $params = $filters;
        $params['export'] = $format;
        return 'reports.php?' . http_build_query($params);
    }
?>

<!DOCTYPE html>
<html>
<head>
    <title>CHS Pet Pantry | Reports</title>
    <link href="css/base.css" rel="stylesheet">
<!-- BANDAID FIX FOR HEADER BEING WEIRD -->
<?php
$tailwind_mode = true;
require_once('header.php');
?>
<!-- BANDAID END, REMOVE ONCE SOME GENIUS FIXES -->
    <style>
        /* Reports are wide tables, so this page's box is wider than the usual
           48rem; the options form keeps the usual width */
        .main-content-box { max-width: 80rem; }
        form.signup-form.no-print { max-width: 44rem; margin-left: auto; margin-right: auto; width: 100%; }
        /* On a narrow screen a wide report scrolls inside its box instead of
           widening the page */
        #report fieldset { min-width: 0; }
        .report-table { width: 100%; border-collapse: collapse; text-align: left; }
        .report-table th { background-color: #2E5E6E; color: #fff; padding: .5rem; }
        .report-table td { border-bottom: 1px solid #ccc; padding: .5rem; vertical-align: top; }
        .report-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .5rem; margin-top: 1rem; }
        .report-actions .button { margin: 0; }
        .print-only { display: none; }
        .report-table tr.total-row td { font-weight: bold; border-top: 2px solid #2E5E6E; }


        /* Compact CHS Reports redesign; scoped to this page. */
        .reports-page .main-content-box { max-width: 80rem; padding-top: 1.25rem; }
        .reports-page .reports-options { max-width: 48rem; margin: 0 auto 1.5rem; width: 100%; }
        .reports-page .reports-options .section-box { padding: 1rem 1.15rem; margin-bottom: .75rem; }
        .reports-page .reports-intro { margin: 0 0 .75rem; font-size: .94rem; }
        .reports-page .reports-help { font-size: .87rem; line-height: 1.45; margin: .35rem 0 .75rem; color: #425969; }
        .reports-page .reports-filter-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .8rem 1rem; align-items: end; }
        .reports-page .reports-field { min-width: 0; }
        .reports-page .reports-field-full { grid-column: 1 / -1; }
        .reports-page .reports-field label { display: block; margin: 0 0 .3rem; font-weight: 600; }
        .reports-page .reports-field input, .reports-page .reports-field select { width: 100%; box-sizing: border-box; margin: 0; }
        .reports-page .reports-date-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .8rem 1rem; }
        .reports-page .reports-date-grid .reports-field { min-width: 0; }
        .reports-page .reports-filter-grid [hidden] { display: none !important; }
        .reports-page .reports-button-row { display: flex; flex-wrap: wrap; gap: .6rem; align-items: center; margin-top: .9rem; }
        .reports-page .reports-button { display: inline-flex; align-items: center; justify-content: center; width: auto !important; min-height: 2.35rem; padding: .48rem .95rem !important; margin: 0 !important; border-radius: 4px; font-size: .9rem; font-weight: 600; line-height: 1.2; text-decoration: none; cursor: pointer; background: #286e80; color: #fff; border: 1px solid #286e80; box-shadow: none; }
        .reports-page .reports-button:hover { background: #205969; color: #fff; }
        .reports-page .reports-button-secondary { background: #fff; color: #205969; border-color: #9bc8d3; }
        .reports-page .reports-button-secondary:hover { background: #eef7f9; color: #205969; }
        .reports-page .reports-dashboard { display: flex; justify-content: center; margin: 1rem auto; }
        .reports-page .reports-results { max-width: 100%; }
        .reports-page .reports-results .section-box { min-width: 0; }
        .reports-page .reports-table-wrap { overflow-x: auto; max-width: 100%; }
        .reports-page .report-table { width: 100%; border-collapse: collapse; text-align: left; font-size: .9rem; }
        .reports-page .report-table th { background: #2e5e6e; color: #fff; padding: .6rem .7rem; white-space: nowrap; }
        .reports-page .report-table th a { display: inline-flex; align-items: center; gap: .35rem; color: inherit; text-decoration: none; }
        .reports-page .report-table th a:hover, .reports-page .report-table th a:focus-visible { text-decoration: underline; }
        .reports-page .report-table th .sort-arrow { font-size: .8em; opacity: .85; }

        .reports-page .report-table td { padding: .55rem .7rem; border-bottom: 1px solid #dce7eb; vertical-align: top; }
        .reports-page .report-table tbody tr:nth-child(even) { background: #f3f8fa; }
        .reports-page .report-table tbody tr:hover { background: #eaf4f7; }
        .reports-page .report-actions { display: flex; flex-wrap: wrap; justify-content: flex-start; gap: .5rem; margin-top: .9rem; }
        .reports-page .report-table tr.total-row td { font-weight: 700; border-top: 2px solid #2e5e6e; }
        .reports-page .hero-header h1 { color: #fff !important; }
        @media (max-width: 650px) {
            .reports-page .reports-filter-grid, .reports-page .reports-date-grid { grid-template-columns: 1fr; }
            .reports-page .reports-options .section-box { padding: .85rem; }
        }

        /* Printable report (FR-062): only the report itself is printed */
        @media print {
            .navbar, .navbar-background, .accessibility-btn, .accessibility-modal-backdrop,
            .hero-header, .no-print, .report-actions, .reports-dashboard { display: none !important; }
            .print-only { display: block !important; }
            body, .main-content-box, .signup-form, .section-box { background: #fff !important; box-shadow: none !important; border: none !important; margin: 0 !important; padding: 0 !important; width: 100% !important; max-width: none !important; }
            .report-table th { background-color: #2E5E6E !important; color: #fff !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body class="relative reports-page">

<header class="hero-header">
    <div class="center-header">
        <h1>Reports</h1>
    </div>
</header>

<main>
  <div class="main-content-box">
    <form class="signup-form no-print reports-options" method="get">
        <p class="reports-intro">Choose a report, apply any optional filters, and generate it to view, print, or export. <em>*</em> indicates a required field.</p>

        <?php if (count($errors) > 0): ?>
        <div class="error-toast">
            <p>The report was not generated:</p>
            <ul>
                <?php foreach ($errors as $error): ?>
                <li><?php echo hsc($error) ?></li>
                <?php endforeach ?>
            </ul>
        </div>
        <?php endif ?>

        <fieldset class="section-box mb-4">
            <h3 class="mt-2">Report Options</h3>
            <p class="reports-help">Leave filters blank to include all records. Available filters change based on the report selected.</p>
            <div class="blue-div"></div>
            <div class="reports-filter-grid">
                <div class="reports-field reports-field-full">
                    <label for="report_type"><em>* </em>Report Type</label>
                    <select id="report_type" name="report_type" required>
                        <option value="">Select a report</option>
                        <?php foreach ($reportTypes as $key => $type): ?>
                        <option value="<?php echo hsc($key) ?>"<?php if ($key === $filters['report_type']) echo ' selected' ?>><?php echo hsc($type['title']) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div id="participant-filter" class="reports-field reports-field-full">
                    <label for="participant_id"><em>* </em>Participant ID</label>
                    <input type="text" id="participant_id" name="participant_id" autocomplete="off" placeholder="Ex. PP00012 (shown on the participant's record)" value="<?php echo hsc($filters['participant_id']) ?>">
                </div>
                <div id="date-filters" class="reports-field reports-field-full reports-date-grid">
                    <div class="reports-field">
                        <label for="start_date">Start Date</label>
                        <input type="date" id="start_date" name="start_date" value="<?php echo hsc($filters['start_date']) ?>">
                    </div>
                    <div class="reports-field">
                        <label for="end_date">End Date</label>
                        <input type="date" id="end_date" name="end_date" value="<?php echo hsc($filters['end_date']) ?>">
                    </div>
                </div>
                <div id="location-filter" class="reports-field reports-field-full">
                    <label for="location">Location</label>
                    <select id="location" name="location">
                        <option value="">All locations</option>
                        <?php foreach ($locations as $location): ?>
                        <option value="<?php echo hsc($location) ?>"<?php if ($location === $filters['location']) echo ' selected' ?>><?php echo hsc($location) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
            </div>
        </fieldset>
        <div class="reports-button-row">
            <button type="submit" class="reports-button">Generate Report</button>
        </div>
    </form>

    <?php if ($report !== null): ?>
    <div class="signup-form reports-results" id="report">
        <fieldset class="section-box mb-4">
            <p class="print-only">Culpeper Humane Society Pet Pantry</p>
            <h3><?php echo hsc($report['title']) ?></h3>
            <?php foreach ($filterSummary as $line): ?>
            <p><?php echo hsc($line) ?></p>
            <?php endforeach ?>
            <p class="mb-2">Generated <?php echo hsc($generatedAt) ?> &middot; <?php echo hsc($recordLabel) ?></p>
            <?php if (isset($report['note'])): ?>
            <p class="mb-2"><em><?php echo hsc($report['note']) ?></em></p>
            <?php endif ?>
            <div class="blue-div"></div>

            <?php if (count($rows) == 0): ?>
            <?php // No matching data is an empty result, not an error (UC-13 alternate flow) ?>
            <p><strong><?php echo hsc($emptyMessage) ?></strong></p>
            <?php else: ?>
            <div class="reports-table-wrap">
                <table class="report-table">
                    <thead>
                        <tr>
                            <?php foreach ($report['columns'] as $columnIndex => $column): ?>
                            <th scope="col"<?php if ($filters['sort_col'] === (string) $columnIndex) echo ' aria-sort="' . ($filters['sort_dir'] === 'desc' ? 'descending' : 'ascending') . '"' ?>>
                                <a href="<?php echo hsc(report_sort_url($filters, $columnIndex)) ?>" title="Sort by <?php echo hsc($column) ?>">
                                    <?php echo hsc($column) ?>
                                    <span class="sort-arrow" aria-hidden="true"><?php echo $filters['sort_col'] === (string) $columnIndex ? ($filters['sort_dir'] === 'desc' ? '▼' : '▲') : '↕' ?></span>
                                </a>
                            </th>
                            <?php endforeach ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r => $row): ?>
                        <tr<?php if ($hasTotalRow && $r == count($rows) - 1) echo ' class="total-row"' ?>>
                            <?php foreach ($row as $value): ?>
                            <td><?php echo nl2br(hsc($value)) ?></td>
                            <?php endforeach ?>
                        </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <?php endif ?>

            <div class="report-actions">
                <button type="button" class="reports-button reports-button-secondary" onclick="window.print()">Print</button>
                <a href="<?php echo hsc(report_export_url($filters, 'csv')) ?>" class="reports-button reports-button-secondary">Export CSV</a>
                <a href="<?php echo hsc(report_export_url($filters, 'xlsx')) ?>" class="reports-button reports-button-secondary">Export Excel</a>
                <a href="<?php echo hsc(report_export_url($filters, 'pdf')) ?>" class="reports-button reports-button-secondary">Export PDF</a>
            </div>
        </fieldset>
    </div>
    <?php endif ?>

    <div class="reports-dashboard no-print">
        <a href="index.php" class="reports-button reports-button-secondary">Return to Dashboard</a>
    </div>
  </div>
</main>

<script>
    // Show only the filters the chosen report supports. Hidden filters are
    // disabled so they are not sent; the server ignores them anyway.
    const reportType = document.getElementById('report_type');
    const filterGroups = {
        participant: document.getElementById('participant-filter'),
        dates: document.getElementById('date-filters'),
        location: document.getElementById('location-filter')
    };
    const reportFilters = <?php echo json_encode(array_map(function ($type) {
        return $type['filters'];
    }, $reportTypes)) ?>;
    const participantInput = document.getElementById('participant_id');

    function updateReportFilters() {
        const supported = reportFilters[reportType.value] || ['dates', 'location'];
        Object.keys(filterGroups).forEach(name => {
            const show = supported.includes(name);
            filterGroups[name].hidden = !show;
            filterGroups[name].querySelectorAll('input, select').forEach(control => {
                control.disabled = !show;
            });
        });
        // The participant history report needs a participant ID
        participantInput.required = supported.includes('participant');
    }

    reportType.addEventListener('change', updateReportFilters);

    updateReportFilters();
</script>

</body>
</html>
