<?php

session_cache_expire(30);
session_start();
require_once(__DIR__ . '/include/sessionTimeout.php'); // 30-minute inactivity sign-out (NFR-SEC-005)

$loggedIn = false;
$accessLevel = 0;
$userID = null;

if (isset($_SESSION['_id'])) {
    $loggedIn = true;
    $accessLevel = $_SESSION['access_level'];
    $userID = $_SESSION['_id'];
}

// Volunteers and admins can remove pets; only admins can deactivate,
// reactivate or delete a participant
if ($accessLevel < 1) {
    header('Location: index.php');
    die();
}
$canManageParticipants = $accessLevel >= 2;

require_once('database/dbParticipants.php');
require_once('database/dbPets.php');
require_once('database/dbParticipantDistributions.php');

// A participant's last distribution date for the list, or "None"
function last_distribution_label($lastDates, $participantID) {
    return isset($lastDates[$participantID])
        ? date('M j, Y', strtotime($lastDates[$participantID]))
        : 'None';
}

// Mark pet as inactive when the "Mark Inactive" button is clicked
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_pet'])) {

    $petID = $_POST['pet_id'] ?? '';

    if ($petID !== '') {
        deactivate_pet($petID);

        header(
    'Location: deleteParticipantPet.php?participant_id=' .
    urlencode($_GET['participant_id'])
);
die();
    }
}

// Delete a pet
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_pet'])) {

    $petID = $_POST['pet_id'] ?? '';

    if ($petID !== '') {

        delete_pet($petID);

        header(
            'Location: deleteParticipantPet.php?participant_id=' .
            urlencode($_GET['participant_id'])
        );

        die();
    }
}

// Mark a pet as active again
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activate_pet'])) {

    $petID = $_POST['pet_id'] ?? '';

    if ($petID !== '') {

        activate_pet($petID);

        header(
            'Location: deleteParticipantPet.php?participant_id=' .
            urlencode($_GET['participant_id'])
        );

        die();
    }
}

// The participant actions below are admin-only. A volunteer's request is
// refused here, not just hidden on the page.
$participantActions = array('deactivate_participant', 'activate_participant', 'delete_participant');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canManageParticipants
        && count(array_intersect($participantActions, array_keys($_POST))) > 0) {
    $participantID = (isset($_POST['participant_id']) && is_string($_POST['participant_id'])) ? $_POST['participant_id'] : '';
    header(
        'Location: deleteParticipantPet.php?participant_id=' .
        urlencode($participantID) . '&notAllowed'
    );
    die();
}

// Mark participant inactive
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deactivate_participant'])) {

    $participantID = $_POST['participant_id'] ?? '';

    if ($participantID !== '') {

        deactivate_participant($participantID);

        header(
            'Location: deleteParticipantPet.php?participant_id=' .
            urlencode($participantID)
        );

        die();
    }
}


// Mark participant active
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activate_participant'])) {

    $participantID = $_POST['participant_id'] ?? '';

    if ($participantID !== '') {

        activate_participant($participantID);

        header(
            'Location: deleteParticipantPet.php?participant_id=' .
            urlencode($participantID)
        );

        die();
    }
}


// Delete participant
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_participant'])) {

    $participantID = $_POST['participant_id'] ?? '';

    if ($participantID !== '') {

        // Saves the audit record with the deletion (NFR-SEC-007)
        $deleted = delete_participant($participantID, $userID);

        header(
            'Location: deleteParticipantPet.php?participant_id=' .
            urlencode($participantID) . ($deleted ? '' : '&deleteFailed')
        );

        die();
    }
}

// Search results
$searchResults = [];
$searchTerm = '';

if (isset($_GET['q'])) {
    $searchTerm = trim($_GET['q']);

    if ($searchTerm !== '') {
        $searchResults = find_participants($searchTerm, 100, true);
    }
}

// Selected participant
$selectedParticipant = null;
$participantPets = [];

if (isset($_GET['participant_id'])) {

    $participantID = $_GET['participant_id'];

    $selectedParticipant = retrieve_participant($participantID);

    if ($selectedParticipant) {
        $participantPets = get_pets_by_participant($participantID, true);
    }
}

$lastDistributionDates = get_last_distribution_dates(array_merge(
    array_map(function ($participant) {
        return $participant->get_id();
    }, $searchResults),
    $selectedParticipant ? array($selectedParticipant->get_id()) : array()
));

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link href="./css/base.css" rel="stylesheet">

    <title>Remove Participant / Pet</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f7f7f7;
            margin: 0;
        }

        .page-container {
            width: 90%;
            max-width: 900px;
            margin: 50px auto;
        }

        .remove-box {
            background-color: white;
            padding: 30px;
            border-radius: 10px;
            border: 1px solid #ccc;
        }

        .remove-box h2 {
            color: #1f5968;
            margin-top: 0;
        }

        .search-form {
            margin-top: 25px;
        }

        .search-form label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .search-form input {
            width: 100%;
            padding: 10px;
            font-size: 16px;
            box-sizing: border-box;
            margin-bottom: 15px;
        }

        .search-button {
            background-color: #1f5968;
            color: white;
            border: none;
            padding: 10px 20px;
            font-size: 16px;
            border-radius: 5px;
            cursor: pointer;
        }

        .search-button:hover {
            background-color: #174550;
        }

        .search-results {
    margin-top: 30px;
}

.search-results h3 {
    color: #1f5968;
}

.record-table-wrap {
    overflow-x: auto;
    margin-top: 15px;
}

.record-table {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
}

.record-table th {
    background-color: #1f5968;
    color: white;
    padding: 10px;
    white-space: nowrap;
}

.record-table td {
    padding: 10px;
    border-bottom: 1px solid #ccc;
    vertical-align: middle;
}

.select-button {
    display: inline-block;
    white-space: nowrap;
    background-color: #1f5968;
    color: white;
    text-decoration: none;
    padding: 8px 15px;
    border-radius: 5px;
}

.select-button:hover {
    background-color: #174550;
}

.selected-participant {
    margin-top: 30px;
    border-top: 2px solid #1f5968;
    padding-top: 20px;
}

.selected-participant h3 {
    color: #1f5968;
}

.participant-info {
    border: 1px solid #ccc;
    border-radius: 8px;
    padding: 15px;
    margin-top: 10px;
}

.participant-info p {
    margin: 5px 0;
}

/* Pet action buttons sit side by side in the table's last column */
.pet-actions {
    white-space: nowrap;
}

.pet-actions form {
    display: inline-block;
}

.pet-actions .remove-button,
.pet-actions .delete-button,
.pet-actions .active-button {
    display: inline-block;
    width: auto;
    margin: 2px;
}

.remove-button {
    background-color: #c1bfbf;
    color: white;
    border: none;
    padding: 8px 15px;
    margin-top: 10px;
    border-radius: 5px;
    cursor: pointer;
    font-size: 14px;
}

.remove-button:hover {
    background-color: #f8acaa;
}

.delete-button {
    background-color: #8b0000;
    color: white;
    border: none;
    padding: 8px 15px;
    margin-top: 10px;
    border-radius: 5px;
    cursor: pointer;
    font-size: 14px;
}

.delete-button:hover {
    background-color: #660000;
}

.active-button {
    background-color: #2e7d32;
    color: white;
    border: none;
    padding: 8px 15px;
    margin-top: 10px;
    border-radius: 5px;
    cursor: pointer;
    font-size: 14px;
}

.active-button:hover {
    background-color: #1f5c23;
}

.not-allowed {
    border-left: 4px solid #dc2626;
    background-color: #fef2f2;
    color: #991b1b;
    padding: 10px 15px;
}

/* base.css gives buttons 94% width; center them instead of leaving them at the left edge */
.search-button, .remove-button, .delete-button, .active-button {
    display: block;
    margin-left: auto;
    margin-right: auto;
}

    </style>
</head>

<body>

<?php require 'header.php'; ?>

<div class="page-container">

    <div class="remove-box">

        <h2><?php echo $canManageParticipants ? 'Remove Participant / Pet' : 'Remove Pet'; ?></h2>

        <p>
            <?php if ($canManageParticipants): ?>
            Search for the participant whose account or pet you would like to remove.
            <?php else: ?>
            Search for the participant whose pet you would like to remove.
            <?php endif; ?>
        </p>

        <?php if (isset($_GET['notAllowed'])): ?>
        <p class="not-allowed">Only an administrator can deactivate or delete a participant.</p>
        <?php endif; ?>
        <?php if (isset($_GET['deleteFailed'])): ?>
        <p class="not-allowed" role="alert">The participant could not be deleted. Please try again.</p>
        <?php endif; ?>

        <form class="search-form"
              method="get"
              action="deleteParticipantPet.php">

            <label for="q">
                Participant ID, Name, Address, or Phone Number
            </label>

            <input
                type="text"
                id="q"
                name="q"
                maxlength="<?php echo PARTICIPANT_SEARCH_MAX_LENGTH; ?>"
                placeholder="Ex. 12, Maria Gonzalez, or 540-555-0101"
                required
            >

            <button class="search-button" type="submit">
                Search
            </button>

        </form>

        <?php if (isset($_GET['q'])): ?>

    <div class="search-results">

        <h3>Search Results</h3>

        <?php if (empty($searchResults)): ?>

            <p>No participants were found.</p>

        <?php else: ?>

            <div class="record-table-wrap">
            <table class="record-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Last Distribution</th>
                        <th>ID</th>
                        <th>Address</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
            <?php foreach ($searchResults as $participant): ?>
                    <tr>
                        <td>
                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $participant->get_first_name() . ' ' .
                                    $participant->get_last_name()
                                );
                                ?>
                            </strong>
                        </td>
                        <td><?php echo htmlspecialchars(last_distribution_label($lastDistributionDates, (int) $participant->get_id())); ?></td>
                        <td><?php echo htmlspecialchars($participant->get_display_id()); ?></td>
                        <td><?php echo htmlspecialchars((string) $participant->get_street_address()); ?></td>
                        <td><?php echo htmlspecialchars($participant->get_status()); ?></td>
                        <td>
                            <a class="select-button"
                               href="deleteParticipantPet.php?participant_id=<?php echo urlencode($participant->get_id()); ?>">
                                Select Participant
                            </a>
                        </td>
                    </tr>
            <?php endforeach; ?>
                </tbody>
            </table>
            </div>

        <?php endif; ?>

    </div>

<?php endif; ?>

    <?php if ($selectedParticipant): ?>

    <div class="selected-participant">

        <h3>Selected Participant</h3>

        <div class="participant-info">

            <strong>
                <?php
                echo htmlspecialchars(
                    $selectedParticipant->get_first_name() . ' ' .
                    $selectedParticipant->get_last_name()
                );
                ?>
            </strong>

            <p>
                Participant ID:
                <?php echo htmlspecialchars($selectedParticipant->get_display_id()); ?>
            </p>

            <p>
                <?php echo htmlspecialchars((string) $selectedParticipant->get_street_address()); ?>
            </p>

            <p>
                Status:
                <?php echo htmlspecialchars($selectedParticipant->get_status()); ?>
            </p>

            <p>
                Last distribution:
                <?php echo htmlspecialchars(last_distribution_label($lastDistributionDates, (int) $selectedParticipant->get_id())); ?>
            </p>
            <?php if ($selectedParticipant->get_status() === 'Deleted'): ?>

    <p><strong>This participant has been deleted.</strong></p>
    <?php if ($canManageParticipants): ?>
    <?php foreach (get_participant_deletion_audit((int) $selectedParticipant->get_id()) as $auditRow): ?>
    <p>Deleted <?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($auditRow['created_at']))); ?>
        by the <?php echo htmlspecialchars($auditRow['account_id']); ?> account
        (status before: <?php echo htmlspecialchars((string) $auditRow['previous_status']); ?>).</p>
    <?php endforeach; ?>
    <?php endif; ?>

<?php elseif (!$canManageParticipants): ?>

    <p>Only an administrator can deactivate or delete a participant.</p>

<?php else: ?>

    <?php if ($selectedParticipant->get_status() === 'Active'): ?>

    <!-- Mark Participant Inactive -->
    <form method="post" action="deleteParticipantPet.php">

        <input type="hidden"
               name="participant_id"
               value="<?php echo htmlspecialchars($selectedParticipant->get_id()); ?>">

        <button type="submit"
                name="deactivate_participant"
                class="remove-button"
                onclick="return confirm('Are you sure you want to mark this participant as inactive?');">
            Mark Inactive
        </button>

    </form>

    <?php elseif ($selectedParticipant->get_status() === 'Inactive'): ?>

    <p><strong>This participant is inactive.</strong></p>

    <!-- Mark Participant Active -->
    <form method="post" action="deleteParticipantPet.php">

        <input type="hidden"
               name="participant_id"
               value="<?php echo htmlspecialchars($selectedParticipant->get_id()); ?>">

        <button type="submit"
                name="activate_participant"
                class="active-button"
                onclick="return confirm('Are you sure you want to mark this participant as active again?');">
            Mark Active
        </button>

    </form>

    <?php endif; ?>

    <!-- Delete Participant: any status but Deleted, including Expired and DND -->
    <form method="post" action="deleteParticipantPet.php">

        <input type="hidden"
               name="participant_id"
               value="<?php echo htmlspecialchars($selectedParticipant->get_id()); ?>">

        <button type="submit"
                name="delete_participant"
                class="delete-button"
                onclick="return confirm('Are you sure you want to delete this participant?');">
            Delete Participant
        </button>

    </form>

<?php endif; ?>

        </div>


        <h3>Pets</h3>

        <?php if (empty($participantPets)): ?>

            <p>This participant does not have any pets registered.</p>

        <?php else: ?>

            <div class="record-table-wrap">
            <table class="record-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Species</th>
                        <th>Breed</th>
                        <th>Age (Years)</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
            <?php foreach ($participantPets as $pet): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($pet->get_name()); ?></strong></td>
                        <td><?php echo htmlspecialchars($pet->get_species()); ?></td>
                        <td><?php echo htmlspecialchars($pet->get_breed() ?? 'Not provided'); ?></td>
                        <td><?php echo htmlspecialchars(pet_age_label($pet->get_current_age_years())); ?></td>
                        <td><?php echo htmlspecialchars($pet->get_status()); ?></td>
                        <td class="pet-actions">

                    <?php if ($pet->get_status() === 'Active'): ?>

    <!-- Mark Inactive -->
    <form method="post"
          action="deleteParticipantPet.php?participant_id=<?php
              echo urlencode($selectedParticipant->get_id());
          ?>">

        <input type="hidden"
               name="pet_id"
               value="<?php echo htmlspecialchars($pet->get_id()); ?>">

        <button type="submit"
                name="remove_pet"
                class="remove-button"
                onclick="return confirm('Are you sure you want to mark this pet as inactive?');">
            Mark Inactive
        </button>

    </form>

    <!-- Delete Pet -->
    <form method="post"
          action="deleteParticipantPet.php?participant_id=<?php
              echo urlencode($selectedParticipant->get_id());
          ?>">

        <input type="hidden"
               name="pet_id"
               value="<?php echo htmlspecialchars($pet->get_id()); ?>">

        <button type="submit"
                name="delete_pet"
                class="delete-button"
                onclick="return confirm('Are you sure you want to delete this pet?');">
            Delete Pet
        </button>

    </form>


<?php elseif (in_array($pet->get_status(), array('Inactive', 'Rehomed', 'Deceased'), true)): ?>

    <!-- Mark Active -->
<form method="post"
      action="deleteParticipantPet.php?participant_id=<?php
          echo urlencode($selectedParticipant->get_id());
      ?>">

    <input type="hidden"
           name="pet_id"
           value="<?php echo htmlspecialchars($pet->get_id()); ?>">

    <button type="submit"
            name="activate_pet"
            class="active-button"
            onclick="return confirm('Are you sure you want to mark this pet as active again?');">
        Mark Active
    </button>

</form>

    <!-- An inactive, rehomed or deceased pet can still be deleted -->
    <form method="post"
          action="deleteParticipantPet.php?participant_id=<?php
              echo urlencode($selectedParticipant->get_id());
          ?>">

        <input type="hidden"
               name="pet_id"
               value="<?php echo htmlspecialchars($pet->get_id()); ?>">

        <button type="submit"
                name="delete_pet"
                class="delete-button"
                onclick="return confirm('Are you sure you want to delete this pet?');">
            Delete Pet
        </button>

    </form>


<?php elseif ($pet->get_status() === 'Deleted'): ?>

    This pet has been deleted.

<?php endif; ?>

                        </td>
                    </tr>
            <?php endforeach; ?>
                </tbody>
            </table>
            </div>

        <?php endif; ?>

    </div>

<?php endif; ?>

    </div>

</div>

</body>
</html>