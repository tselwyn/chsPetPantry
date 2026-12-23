<?php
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
    // Volunteers and admins (SRS UC-02 to UC-07)
    if ($accessLevel < 1) {
        header('Location: index.php');
        die();
    }

    require_once('include/output.php');
    require_once('database/dbParticipants.php');
    require_once('database/dbPets.php');
    require_once('database/dbParticipantAlerts.php');

    // Most results shown at once; type more to narrow the search
    $resultLimit = 100;
    $term = isset($_GET['q']) ? trim($_GET['q']) : null;

    // The hidden row under a participant's result listing their pets
    function participant_search_pets_row($participantId, $pets) {
        echo '
                                    <tr class="pets-row" id="pets-' . $participantId . '" hidden>
                                        <td colspan="10">';
        if (count($pets) == 0) {
            echo 'This participant has no pets registered.';
        } else {
            echo '
                                            <table>
                                                <thead>
                                                    <tr>
                                                        <th>Name</th>
                                                        <th>Species</th>
                                                        <th>Breed</th>
                                                        <th>Age (Years)</th>
                                                        <th>Sex</th>
                                                        <th>Spayed/Neutered</th>
                                                        <th>Rabies Current</th>
                                                        <th>Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>';
            foreach ($pets as $pet) {
                $age = pet_age_label($pet->get_current_age_years()); // counts up over time (FR-077)
                echo '
                                                    <tr>
                                                        <td>' . hsc($pet->get_name()) . '</td>
                                                        <td>' . hsc($pet->get_species()) . '</td>
                                                        <td>' . hsc($pet->get_breed()) . '</td>
                                                        <td>' . hsc($age) . '</td>
                                                        <td>' . hsc($pet->get_sex()) . '</td>
                                                        <td>' . hsc($pet->get_spay_neuter_status()) . '</td>
                                                        <td>' . hsc($pet->get_rabies_status()) . '</td>
                                                        <td>' . hsc($pet->get_status()) . '</td>
                                                    </tr>';
            }
            echo '
                                                </tbody>
                                            </table>';
        }
        echo '</td>
                                    </tr>';
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>CHS Pet Pantry | Participant Search</title>
    <link href="css/normal_tw.css" rel="stylesheet">
<!-- BANDAID FIX FOR HEADER BEING WEIRD -->
<?php
$tailwind_mode = true;
require_once('header.php');
?>
<style>
        /* CHS colors, matching the dashboard and login page. normal_tw.css
           still has the old CCDA blue, so this page overrides it. */
        :root {
            --chs-teal: #1f5968;
            --chs-teal-dark: #17444f;
            --chs-accent: #50bfd3;
            --chs-tint: #eef7f9;
            --chs-border: #d3e4e8;
        }

        body, main {
            background-color: white;
        }

        .hero-header {
            background-color: var(--chs-teal);
        }

        /* Not .main-content-box: normal_tw.css makes that blue with a layered
           !important, which no rule on this page can override */
        .search-card {
            background-color: white;
            border: 1px solid var(--chs-border);
            border-radius: 0.75rem;
            color: #374151;
            box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
        }

        .search-card h2,
        .search-card h3,
        .search-card label {
            color: var(--chs-teal);
        }

        .sub-text {
            color: #4b5563;
        }

        .search-card input[type="text"]:focus {
            outline: none;
            border-color: var(--chs-accent);
            box-shadow: 0 0 0 2px var(--chs-accent);
        }

        .blue-button {
            background-color: var(--chs-teal);
            font-weight: 600;
            transition: background-color .3s;
        }

        .blue-button:hover,
        .blue-button:focus-visible {
            background-color: var(--chs-teal-dark);
        }

        .blue-button:focus-visible,
        .return-button:focus-visible,
        .participant-results a:focus-visible {
            outline: 2px solid var(--chs-accent);
            outline-offset: 2px;
        }

        .return-button {
            display: inline-block;
            background-color: white;
            border: 2px solid var(--chs-teal);
            color: var(--chs-teal);
            font-weight: 600;
        }

        .return-button:hover {
            background-color: var(--chs-tint);
        }

        .error-block {
            border-left: 4px solid #dc2626;
            background-color: #fef2f2;
            color: #991b1b;
            text-align: left;
            font-weight: 500;
        }

        /* Shown when a search finds nobody (UC-02 alternate flow) */
        .no-match-register {
            margin-top: 1rem;
            text-align: center;
        }

        .no-match-register p {
            margin-bottom: 0.75rem;
        }

        .register-new-link {
            display: inline-block;
            color: white;
            padding: 0.6rem 1.25rem;
            border-radius: 0.375rem;
            text-decoration: none;
        }

        .register-new-link:focus-visible {
            outline: 2px solid var(--chs-accent);
            outline-offset: 2px;
        }

        .participant-results {
            border: 1px solid var(--chs-border);
            border-radius: 0.5rem;
        }

        .participant-results table {
            border: none;
            font-size: 1rem;
            color: #374151;
        }

        .participant-results th {
            background-color: var(--chs-teal);
            color: white;
            padding: 0.75rem 1rem;
            white-space: nowrap;
        }

        .participant-results td {
            padding: 0.75rem 1rem;
        }

        .participant-results tbody tr {
            border-bottom: 1px solid var(--chs-border);
        }

        .participant-results tbody tr:last-child {
            border-bottom: none;
        }

        .participant-results tbody tr:hover {
            background-color: var(--chs-tint);
        }

        .participant-results a.participant-link {
            color: var(--chs-teal);
            font-weight: 600;
            text-decoration: underline;
            white-space: nowrap;
        }

        .participant-results .alert-flag {
            display: inline-block;
            margin-left: 0.25rem;
            padding: 0 0.5rem;
            border-radius: 9999px;
            background-color: #fef2f2;
            color: #991b1b;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .participant-results .alert-category {
            background-color: #fffbeb;
            color: #92400e;
        }

        .participant-results .alert-restriction {
            background-color: #fef2f2;
            color: #991b1b;
        }

        .participant-results .alert-flag {
            margin-top: 0.25rem;
            white-space: nowrap;
        }

        .participant-results a.participant-edit-link {
            display: inline-block;
            padding: 0.375rem 0.75rem;
            border-radius: 0.5rem;
            background-color: var(--chs-teal);
            color: white;
            font-weight: 600;
            white-space: nowrap;
            text-decoration: none;
            transition: background-color .3s;
        }

        .participant-results a.participant-edit-link:hover {
            background-color: var(--chs-teal-dark);
        }

        .info-section .blue-div {
            background-color: var(--chs-accent);
        }

        /* Pet count and View Pets open the pets row under a participant */
        .participant-results button.pet-count-toggle {
            color: var(--chs-teal);
            font-weight: 600;
            text-decoration: underline;
            background: none;
            border: none;
            padding: 0;
            cursor: pointer;
        }

        .participant-results button.view-pets-button {
            display: inline-block;
            margin-top: 0.25rem;
            padding: 0.375rem 0.75rem;
            border-radius: 0.5rem;
            border: 2px solid var(--chs-teal);
            background-color: white;
            color: var(--chs-teal);
            font-weight: 600;
            white-space: nowrap;
            cursor: pointer;
        }

        .participant-results button.view-pets-button:hover,
        .participant-results button.view-pets-button[aria-expanded="true"] {
            background-color: var(--chs-tint);
        }

        .participant-results button:focus-visible {
            outline: 2px solid var(--chs-accent);
            outline-offset: 2px;
        }

        .participant-results tbody tr.pets-row,
        .participant-results tbody tr.pets-row:hover {
            background-color: var(--chs-tint);
        }

        .participant-results .pets-row table {
            width: 100%;
            background-color: white;
            border: 1px solid var(--chs-border);
            font-size: 0.9rem;
        }

        .participant-results .pets-row th {
            background-color: var(--chs-tint);
            color: var(--chs-teal);
            padding: 0.5rem 0.75rem;
        }

        .participant-results .pets-row td {
            padding: 0.5rem 0.75rem;
        }

        /* Compact search-first layout; existing result and alert logic is unchanged. */
        /* Use the screen width so the action buttons fit without scrolling the table */
        .search-card { max-width: 1500px; margin: 0 auto; }
        main .search-card.w-\[80\%\] { width: calc(100% - 32px); }
        .search-card > .text-center { margin-bottom: 1rem; }
        .search-input-row { display: flex; gap: 0.75rem; align-items: stretch; margin-top: 0.4rem; }
        .search-input-row input[type="text"] { min-width: 0; flex: 1; }
        .search-submit { width: auto !important; min-width: 125px; padding: 0.5rem 1.25rem; cursor: pointer; border-radius: 0.375rem; }
        .search-results { margin-top: 1.5rem; }
        .search-results:empty { display: none; }
        .search-results h3 { margin-bottom: 0.75rem; }
        .participant-results td { vertical-align: middle; }
        /* Tighter cells so the whole table fits on a laptop; on a tablet the
           action buttons stay pinned to the right while the rest scrolls */
        .participant-results th, .participant-results td { padding: 0.6rem 0.65rem; }
        .participant-results table { font-size: 0.95rem; }
        .participant-results > table > thead > tr > th:last-child,
        .participant-results > table > tbody > tr:not(.pets-row) > td:last-child {
            position: sticky; right: 0; z-index: 1;
        }
        .participant-results > table > tbody > tr:not(.pets-row) > td:last-child {
            background: #fff; box-shadow: -6px 0 8px -6px rgb(0 0 0 / 0.25);
        }
        .participant-results > table > tbody > tr:not(.pets-row):hover > td:last-child { background: var(--chs-tint); }
        /* Stacked so the table fits; Record Distribution stays on top */
        .participant-actions { display: flex; flex-direction: column; align-items: stretch; gap: 0.35rem; min-width: 150px; }
        .participant-actions > * { text-align: center; white-space: nowrap; }
        .participant-results .participant-actions .view-pets-button { margin-top: 0; }
        .participant-results .participant-actions .participant-edit-link { padding: 0.45rem 0.65rem; font-size: 0.85rem; }
        .participant-results .participant-actions .primary-action { background: #17444f; }
        .participant-results .participant-actions .primary-action:hover { background: #10343c; }
        @media (max-width: 700px) {
            .search-card { width: 96% !important; padding: 1rem !important; }
            .search-input-row { flex-direction: column; }
            .search-submit { width: 100% !important; }
            .participant-actions { min-width: 140px; }
        }
</style>
<!-- BANDAID END, REMOVE ONCE SOME GENIUS FIXES -->
</head>
<body>

<header class="hero-header">
    <div class="center-header">
        <h1>Participant Search</h1>
    </div>
</header>

<main>
    <div class="search-card w-[80%] p-8">

        <div class="text-center mb-8">
            <h2>Find a Participant</h2>
            <p class="sub-text">Search by participant ID, name, address, or phone number.</p>
        </div>

        <form id="participant-search" class="space-y-6" method="get">
            <div class="search-controls">
                <label for="q">ID, Name, Address, or Phone Number</label>
                <div class="search-input-row">
                    <input type="text" id="q" name="q" class="w-full" maxlength="<?php echo PARTICIPANT_SEARCH_MAX_LENGTH; ?>" value="<?php if ($term !== null) echo hsc($term); ?>" placeholder="Ex. 12, Maria Gonzalez, 412 Princess Anne St, or 540-555-0101" autofocus>
                    <input type="submit" value="Search" class="blue-button search-submit">
                </div>
            </div>
        </form>
        <section class="search-results" aria-label="Participant search results">
        <?php
            if ($term !== null) {
                if ($term === '') {
                    echo '<div class="error-block">Enter an ID, name, address, or phone number to search.</div>';
                } else if (mb_strlen($term) > PARTICIPANT_SEARCH_MAX_LENGTH) {
                    echo '<div class="error-block">Use at most ' . PARTICIPANT_SEARCH_MAX_LENGTH . ' characters.</div>';
                } else {
                    echo "<h3>Search Results</h3>";
                    $participants = find_participants($term, $resultLimit);

                    if (count($participants) > $resultLimit) {
                        $participants = array_slice($participants, 0, $resultLimit);
                        echo '<div class="error-block">Showing the first ' . $resultLimit . ' matches only. Type more of the name, address, or phone number to narrow the search.</div>';
                    }

                    if (count($participants) > 0) {
                        $petsByParticipant = get_pets_by_participants(array_map(function ($participant) {
                            return $participant->get_id();
                        }, $participants));
                        // Retrieve only active alerts for each participant in the results.
                        $alertsByParticipant = array();
                        foreach ($participants as $searchParticipant) {
                            $searchId = (int) $searchParticipant->get_id();
                            $alertsByParticipant[$searchId] = get_participant_alerts($searchId);
                        }
                        echo '
                        <div class="participant-results overflow-x-auto">
                            <table>
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>First</th>
                                        <th>Last</th>
                                        <th>Address</th>
                                        <th>Phone</th>
                                        <th>Location</th>
                                        <th>Status</th>
                                        <th>Pets</th>
                                        <th>Registered</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>';
                        foreach ($participants as $participant) {
                            $participantId = (int) $participant->get_id();
                            $activeAlerts = $alertsByParticipant[$participantId] ?? array();
                            $alert = '';
                            $seenTypes = array();
                            foreach ($activeAlerts as $activeAlert) {
                                $type = $activeAlert['alert_type'];
                                if (in_array($type, $seenTypes, true)) continue;
                                $seenTypes[] = $type;
                                $cssClass = $type === 'Distribution Restriction' ? 'alert-restriction' : 'alert-category';
                                $alert .= ' <span class="alert-flag ' . $cssClass . '">' . hsc($type) . '</span>';
                            }
                            // Preserve the legacy flag if no categorized alerts are active.
                            if (!$activeAlerts && $participant->get_alert()) {
                                $alert = ' <span class="alert-flag">Flagged</span>';
                            }
                            // Some live records have no registration date; strtotime(null) would show Dec 31, 1969
                            $registrationDate = $participant->get_registration_date();
                            $registered = $registrationDate ? date('M j, Y', strtotime($registrationDate)) : 'Not recorded';
                            $phone = (string) $participant->get_phone();
                            $phoneCell = $phone !== ''
                                ? '<a href="tel:' . hsc($phone) . '" class="participant-link">' . formatPhoneNumber($phone) . '</a>'
                                : 'Not recorded';
                            $toggle = 'data-pets-toggle aria-expanded="false" aria-controls="pets-' . $participantId . '"';
                            echo '
                                    <tr>
                                        <td><a href="participantEdit.php?id=' . (int) $participant->get_id() . '" class="participant-link">' . hsc($participant->get_display_id()) . '</a></td>
                                        <td>' . hsc($participant->get_first_name()) . $alert . '</td>
                                        <td>' . hsc($participant->get_last_name()) . '</td>
                                        <td>' . hsc($participant->get_full_address()) . '</td>
                                        <td>' . $phoneCell . '</td>
                                        <td>' . hsc($participant->get_location()) . '</td>
                                        <td>' . hsc($participant->get_status()) . '</td>
                                        <td><button type="button" class="pet-count-toggle" ' . $toggle . ' aria-label="' . (int) $participant->get_pet_count() . ' active pets. Show pets">' . (int) $participant->get_pet_count() . '</button></td>
                                        <td>' . hsc($registered) . '</td>
                                        <td><div class="participant-actions"><a href="distributionRecord.php?id=' . (int) $participant->get_id() . '" class="participant-edit-link primary-action">Record Distribution</a><a href="participantEdit.php?id=' . (int) $participant->get_id() . '" class="participant-edit-link">View / Update</a><a href="distributionHistory.php?id=' . (int) $participant->get_id() . '" class="participant-edit-link">Distribution History</a><button type="button" class="view-pets-button" ' . $toggle . '>View Pets</button></div></td>
                                    </tr>';
                            participant_search_pets_row($participantId, $petsByParticipant[$participantId] ?? array());
                        }
                        echo '
                                </tbody>
                            </table>
                        </div>';
                    } else {
                        // No match: offer registration (UC-02 alternate flow)
                        echo '<div class="error-block">No participants match "' . hsc($term) . '".</div>
                        <div class="no-match-register">
                            <p>If this person is new to the Pet Pantry, register them as a participant.</p>
                            <a href="participantRegister.php" class="blue-button register-new-link">Register new participant</a>
                        </div>';
                    }
                    
                }
            }
        ?>

        </section>
    </div>

    <div class="text-center mt-6">
        <a href="index.php" class="return-button">Return to Dashboard</a>
    </div>

    <script>
        // The pet count and View Pets both show or hide the pets row under a result
        document.querySelectorAll('[data-pets-toggle]').forEach(button => {
            button.addEventListener('click', () => {
                const rowId = button.getAttribute('aria-controls');
                const row = document.getElementById(rowId);
                row.hidden = !row.hidden;
                document.querySelectorAll('[aria-controls="' + rowId + '"]').forEach(toggle => {
                    toggle.setAttribute('aria-expanded', row.hidden ? 'false' : 'true');
                    if (toggle.classList.contains('view-pets-button')) {
                        toggle.textContent = row.hidden ? 'View Pets' : 'Hide Pets';
                    }
                });
            });
        });
    </script>

</main>

</body>
</html>
