<?php
require_once __DIR__ . '/../includes/layout.php';

require_admin();
if (!can_access_results_desk()) {
    http_response_code(403);
    exit('You do not have access to the results desk.');
}

$admin = current_admin();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$wantsJson = $isPost && ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
if ($isPost && !$_POST && !$_FILES && !empty($_SERVER['CONTENT_LENGTH'])) {
    http_response_code(413);
    exit('The photos exceed the upload limit. Choose smaller photos and try again.');
}
if ($isPost) require_csrf();

$workflowFile = __DIR__ . '/../includes/result_workflow.php';
if (!is_readable($workflowFile)) {
    error_log('LPAM winner entry: includes/result_workflow.php is missing or unreadable.');
    http_response_code(503);
    exit('Winner entry is unavailable because includes/result_workflow.php is missing or unreadable. Upload it to the includes folder beside the admin folder.');
}

try {
    require_once $workflowFile;
    $pdo = db();
    $scope = result_sport_scope($pdo, $admin);
    $event = load_result_event($pdo, $id);
    if (!$event || ($scope !== null && !in_array((int)$event['sport_id'], $scope, true))) {
        http_response_code(403);
        exit('You do not have permission to edit this event.');
    }
    if (!array_key_exists('publication_state', $event) || !array_key_exists('revision', $event) || !array_key_exists('gold_coach', $event) || !array_key_exists('gold_tie_team', $event)) {
        error_log('LPAM winner entry: required columns from 2026-11-28-result-workflow.sql are missing.');
        http_response_code(503);
        exit('Winner entry is unavailable. The database is missing result columns (results workflow or tied-medal migration).');
    }
    $areaNames = array_column(delegations(), 'name');
} catch (Throwable $exception) {
    error_log('LPAM winner entry: ' . $exception->getMessage());
    http_response_code(503);
    exit('Winner entry could not load. Ask the site administrator to check the PHP error log for “LPAM winner entry”.');
}

$medals = ['gold' => 'Gold', 'silver' => 'Silver', 'bronze' => 'Bronze'];
$athletesPerMedal = (int)$event['athletes_per_medal'];
$state = $event['publication_state'];
$correctionMode = $state === 'published' && ($_GET['correct'] ?? '') === '1';
$isPublished = in_array($state, ['published', 'locked'], true);
$isArchived = $event['archived_at'] !== null || $event['status'] === 'archived';
$canEdit = !$isArchived && (!$isPublished || $correctionMode);
$values = $event;
$athletes = [];
$tieAthletes = [];
foreach ($medals as $medal => $label) {
    $athletes[$medal] = result_athlete_names($event[$medal . '_player']);
    $tieAthletes[$medal] = result_athlete_names($event[$medal . '_tie_player'] ?? null);
}
$cleanNames = fn(array $names) => array_values(array_filter(array_map('trim', $names), fn($name) => $name !== ''));
$confirmed = false;
$error = '';

if ($isPost) {
    $action = $_POST['action'] ?? '';
    $confirmed = ($_POST['confirm_final'] ?? '') === '1';
    foreach ($medals as $medal => $label) {
        foreach (['team', 'coach', 'tie_team', 'tie_coach'] as $field) {
            $key = $medal . '_' . $field;
            $values[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
        }
        $submitted = (array)($_POST[$medal . '_player'] ?? []);
        $athletes[$medal] = array_map(
            fn($name) => is_string($name) ? $name : '',
            array_slice(array_values($submitted), 0, MAX_ATHLETES_PER_MEDAL + 1)
        );
        $submittedTie = (array)($_POST[$medal . '_tie_player'] ?? []);
        $tieAthletes[$medal] = array_map(
            fn($name) => is_string($name) ? $name : '',
            array_slice(array_values($submittedTie), 0, MAX_ATHLETES_PER_MEDAL + 1)
        );
    }

    try {
        if (!$canEdit) throw new DomainException('This result is locked or the event has been archived.');
        if (!in_array($action, $correctionMode ? ['correct'] : ['draft', 'publish'], true)) {
            throw new DomainException('Choose an available result action.');
        }
        if ($action !== 'draft' && !$confirmed) {
            throw new DomainException('Review the final submission warning and confirm before saving.');
        }
        if (($_POST['athletes_per_medal'] ?? (string)$athletesPerMedal) !== (string)$athletesPerMedal) {
            throw new DomainException('The required number of athletes changed. Open the event again to review its settings.');
        }

        $data = [];
        $photos = [];
        foreach ($medals as $medal => $label) {
            $team = trim($values[$medal . '_team']);
            // Some brackets (for example small wrestling weight classes) award no bronze,
            // and some events with a single entrant award gold only (no silver and no bronze).
            $notAwarded = $medal !== 'gold' && $team === NO_BRONZE_AWARDED;
            if ($notAwarded) {
                if (trim($values[$medal . '_tie_team']) !== '') {
                    throw new DomainException('Clear the tied ' . strtolower($label) . ' winner, or select an Area for the ' . strtolower($label) . ' medal.');
                }
                $team = '';
                $athletes[$medal] = [];
                $values[$medal . '_coach'] = '';
            }
            if ($medal === 'bronze' && $data['silver_team'] === null && $action !== 'draft' && !$notAwarded) {
                throw new DomainException('When no silver is awarded (gold only), choose "No bronze awarded" for the bronze medal too.');
            }
            if ($team === '' && $action !== 'draft' && !$notAwarded) {
                throw new DomainException('Select an Area for the ' . strtolower($label) . ' medal.');
            }
            if ($team !== '' && !in_array($team, $areaNames, true)) {
                throw new DomainException('Select an official Area for the ' . strtolower($label) . ' medal.');
            }
            $data[$medal . '_team'] = $team === '' ? null : $team;
            $names = array_values(array_filter(array_map('trim', $athletes[$medal]), fn($name) => $name !== ''));
            if (count($names) > $athletesPerMedal || ($action !== 'draft' && $athletesPerMedal > 1 && count($names) !== $athletesPerMedal)) {
                throw new DomainException("Enter $athletesPerMedal athlete names for the $label medal.");
            }
            foreach ($names as $name) {
                if (mb_strlen($name) > 150 || preg_match('/\R/u', $name)) {
                    throw new DomainException("Each $label athlete name must fit on one line and be 150 characters or fewer.");
                }
            }
            $data[$medal . '_player'] = implode("\n", $names);
            $data[$medal . '_coach'] = trim($values[$medal . '_coach']);
            if (mb_strlen($data[$medal . '_coach']) > 150) {
                throw new DomainException("The $label coach name must be 150 characters or fewer.");
            }
            // Optional tied winner who shares this medal (for example a dead heat for gold).
            $tieTeam = trim($values[$medal . '_tie_team']);
            $tieNames = $cleanNames($tieAthletes[$medal]);
            if ($tieTeam !== '' && !in_array($tieTeam, $areaNames, true)) {
                throw new DomainException('Select an official Area for the tied ' . strtolower($label) . ' winner.');
            }
            if ($tieTeam === '' && ($tieNames || trim($values[$medal . '_tie_coach']) !== '')) {
                throw new DomainException('Select an Area for the tied ' . strtolower($label) . ' winner, or clear the tied winner fields.');
            }
            if ($tieTeam !== '' && (count($tieNames) > $athletesPerMedal || ($action !== 'draft' && $athletesPerMedal > 1 && count($tieNames) !== $athletesPerMedal))) {
                throw new DomainException("Enter $athletesPerMedal athlete names for the tied $label winner.");
            }
            foreach ($tieNames as $name) {
                if (mb_strlen($name) > 150 || preg_match('/\R/u', $name)) {
                    throw new DomainException("Each tied $label athlete name must fit on one line and be 150 characters or fewer.");
                }
            }
            $data[$medal . '_tie_team'] = $tieTeam === '' ? null : $tieTeam;
            $data[$medal . '_tie_player'] = $tieTeam === '' ? null : implode("\n", $tieNames);
            $data[$medal . '_tie_coach'] = $tieTeam === '' ? null : trim($values[$medal . '_tie_coach']);
            if (mb_strlen((string)$data[$medal . '_tie_coach']) > 150) {
                throw new DomainException("The tied $label coach name must be 150 characters or fewer.");
            }
            $photos[$medal] = read_result_photo_upload($medal, $label);
            $data[$medal . '_photo'] = $event[$medal . '_photo'];
            if (($_POST[$medal . '_remove_photo'] ?? '') === '1') $data[$medal . '_photo'] = null;
            if ($photos[$medal]) $data[$medal . '_photo'] = STORED_RESULT_PHOTO;
        }

        save_result($pdo, $id, $admin, $scope, $event, $_POST['revision'] ?? '', $action, $data, $photos);
        flash('success', match ($action) {
            'draft' => 'Result draft saved. You can continue editing it from the results desk.',
            'correct' => 'Correction published. This result is now permanently locked.',
            'publish' => 'Medal winners published. One correction is available.',
        });
        if ($wantsJson) {
            header('Content-Type: application/json');
            echo json_encode(['redirect' => 'index.php']);
        } else {
            header('Location: index.php', true, 303);
        }
        exit;
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log((string)$exception);
        $error = 'The result could not be saved. Your entries are still here. Please try again.';
    }
    http_response_code(422);
    if ($wantsJson) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $error]);
        exit;
    }
}

$warning = $correctionMode
    ? 'I confirm this correction is final. Saving it permanently locks the result for every administrator.'
    : 'I confirm these winners are final and ready for public publication. This result can be corrected once after submission.';
page_head($isPublished && !$correctionMode ? 'View Result' : 'Enter Winners');
?>
<div class="admin-result-wrap">
<?php if (!$canEdit): ?>
<section class="form-card verified-result-lock">
    <span class="eyebrow"><?= sport_icon($event['sport_name'], $event['icon'], 18) ?> <?= htmlspecialchars($event['sport_name']) ?></span>
    <h1><?= htmlspecialchars($event['name']) ?></h1>
    <p><?= $isArchived ? 'This event is archived.' : ($state === 'locked' ? 'This final result is permanently locked. Its correction has already been used.' : 'This result is final. One correction is available.') ?></p>
    <?php if ($error): ?><div class="notice error" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <div class="verified-medals">
        <?php foreach ($medals as $medal => $label): ?>
            <?php foreach (medal_entries($event, $medal) ?: [['team' => '', 'athletes' => [], 'coach' => '', 'tie' => false]] as $entry): ?>
            <div class="<?= $medal ?>"><?= medal_icon($medal, 21) ?><b><?= $label ?><?= $entry['tie'] ? ' (tied)' : '' ?></b>
                <span><?= htmlspecialchars($entry['team'] ?: ($isArchived ? '' : 'Not awarded')) ?>
                    <?php if ($entry['athletes']): ?> · <?= htmlspecialchars(implode(' · ', $entry['athletes'])) ?><?php endif; ?>
                    <?php if ($entry['coach']): ?> · Coach <?= htmlspecialchars($entry['coach']) ?><?php endif; ?>
                </span>
            </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
    <div class="form-actions">
        <?php if (!$isArchived && $state === 'published'): ?><a class="btn" href="event.php?id=<?= $id ?>&amp;correct=1">Correct verified result</a><?php endif; ?>
        <a class="btn secondary" href="<?= app_url('admin/') ?>">Back to results desk</a>
    </div>
</section>
<?php else: ?>
<form class="form-card result-entry-form" method="post" enctype="multipart/form-data" data-result-entry>
    <?= csrf_field() ?>
    <input type="hidden" name="athletes_per_medal" value="<?= $athletesPerMedal ?>">
    <input type="hidden" name="revision" value="<?= htmlspecialchars((string)($isPost && is_string($_POST['revision'] ?? null) ? $_POST['revision'] : ($event['revision'] ?? ''))) ?>">
    <span class="eyebrow"><?= sport_icon($event['sport_name'], $event['icon'], 18) ?> <?= htmlspecialchars($event['sport_name']) ?></span>
    <h1><?= htmlspecialchars($event['name']) ?></h1>
    <?php if ($event['division']): ?><p><?= htmlspecialchars($event['division']) ?></p><?php endif; ?>
    <p><?= $correctionMode ? 'Check every medal before using your one correction.' : 'Select an Area for each medal. You may select the same Area more than once.' ?></p>
    <div class="notice error" data-result-error role="alert" <?= $error ? '' : 'hidden' ?>><?= htmlspecialchars($error) ?></div>
    <div class="medal-entry-grid">
    <?php foreach ($medals as $medal => $label):
        $team = $values[$medal . '_team'] ?? '';
        $photo = result_photo_url($event[$medal . '_photo'], $id, $medal);
    ?>
        <section class="medal-entry-card <?= $medal ?>">
            <header><span><?= medal_icon($medal, 28) ?></span><b><?= $label ?> medal</b></header>
            <div class="field">
                <label for="<?= $medal ?>-team">Area</label>
                <select required id="<?= $medal ?>-team" name="<?= $medal ?>_team">
                    <option value="">Select an Area</option>
                    <?php if ($medal === 'silver'): ?><option value="<?= NO_BRONZE_AWARDED ?>" <?= $team === NO_BRONZE_AWARDED ? 'selected' : '' ?>>No silver awarded (gold only)</option><?php endif; ?>
                    <?php if ($medal === 'bronze'): ?><option value="<?= NO_BRONZE_AWARDED ?>" <?= $team === NO_BRONZE_AWARDED ? 'selected' : '' ?>>No bronze awarded</option><?php endif; ?>
                    <?php if ($team !== '' && $team !== NO_BRONZE_AWARDED && !in_array($team, $areaNames, true)): ?>
                        <option selected value="<?= htmlspecialchars($team) ?>"><?= htmlspecialchars($team) ?> (unavailable)</option>
                    <?php endif; ?>
                    <?php foreach ($areaNames as $area): ?>
                        <option value="<?= htmlspecialchars($area) ?>" <?= $team === $area ? 'selected' : '' ?>><?= htmlspecialchars($area) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php for ($slot = 0; $slot < max($athletesPerMedal, count($athletes[$medal])); $slot++): ?>
                <div class="field">
                    <label for="<?= $medal ?>-player-<?= $slot ?>"><?= $athletesPerMedal > 1 ? 'Athlete ' . ($slot + 1) : 'Athlete name' ?><?= $athletesPerMedal === 1 ? ' <small>(optional)</small>' : '' ?></label>
                    <input id="<?= $medal ?>-player-<?= $slot ?>" name="<?= $medal ?>_player[]" maxlength="150" <?= $athletesPerMedal > 1 && $slot < $athletesPerMedal ? 'required' : '' ?> value="<?= htmlspecialchars($athletes[$medal][$slot] ?? '') ?>">
                </div>
            <?php endfor; ?>
            <div class="field">
                <label for="<?= $medal ?>-coach">Coach name <small>(optional)</small></label>
                <input id="<?= $medal ?>-coach" name="<?= $medal ?>_coach" maxlength="150" value="<?= htmlspecialchars($values[$medal . '_coach'] ?? '') ?>">
            </div>
            <?php $tieTeam = $values[$medal . '_tie_team'] ?? ''; ?>
            <details class="tie-entry" <?= ($tieTeam !== '' || $cleanNames($tieAthletes[$medal])) ? 'open' : '' ?>>
                <summary>Tied winner <small>(only if two share this <?= strtolower($label) ?> medal)</small></summary>
                <div class="field">
                    <label for="<?= $medal ?>-tie-team">Area of tied winner</label>
                    <select id="<?= $medal ?>-tie-team" name="<?= $medal ?>_tie_team">
                        <option value="">No tie</option>
                        <?php if ($tieTeam !== '' && !in_array($tieTeam, $areaNames, true)): ?>
                            <option selected value="<?= htmlspecialchars($tieTeam) ?>"><?= htmlspecialchars($tieTeam) ?> (unavailable)</option>
                        <?php endif; ?>
                        <?php foreach ($areaNames as $area): ?>
                            <option value="<?= htmlspecialchars($area) ?>" <?= $tieTeam === $area ? 'selected' : '' ?>><?= htmlspecialchars($area) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php for ($slot = 0; $slot < max($athletesPerMedal, count($tieAthletes[$medal])); $slot++): ?>
                    <div class="field">
                        <label for="<?= $medal ?>-tie-player-<?= $slot ?>"><?= $athletesPerMedal > 1 ? 'Tied athlete ' . ($slot + 1) : 'Tied athlete name' ?></label>
                        <input id="<?= $medal ?>-tie-player-<?= $slot ?>" name="<?= $medal ?>_tie_player[]" maxlength="150" value="<?= htmlspecialchars($tieAthletes[$medal][$slot] ?? '') ?>">
                    </div>
                <?php endfor; ?>
                <div class="field">
                    <label for="<?= $medal ?>-tie-coach">Tied winner's coach <small>(optional)</small></label>
                    <input id="<?= $medal ?>-tie-coach" name="<?= $medal ?>_tie_coach" maxlength="150" value="<?= htmlspecialchars($values[$medal . '_tie_coach'] ?? '') ?>">
                </div>
            </details>
            <div class="photo-capture">
                <label for="<?= $medal ?>-photo"><?= $athletesPerMedal > 1 ? 'Team photo' : 'Winner photo' ?></label>
                <?php if ($photo): ?>
                    <div class="current-winner-photo"><img src="<?= htmlspecialchars($photo) ?>" alt=""><span>Saved photo</span></div>
                <?php endif; ?>
                <input class="visually-hidden" id="<?= $medal ?>-camera" type="file" name="<?= $medal ?>_camera" accept="image/png,image/jpeg,image/webp" capture="environment">
                <input class="visually-hidden" id="<?= $medal ?>-photo" type="file" name="<?= $medal ?>_photo" accept="image/png,image/jpeg,image/webp">
                <div class="photo-actions">
                    <label class="btn" for="<?= $medal ?>-camera">Camera</label>
                    <label class="btn secondary" for="<?= $medal ?>-photo">Choose photo</label>
                </div>
                <small data-result-photo-name>JPG, PNG, or WebP</small>
                <?php if ($photo): ?>
                    <label class="remove-photo"><input type="checkbox" name="<?= $medal ?>_remove_photo" value="1" <?= ($_POST[$medal . '_remove_photo'] ?? '') === '1' ? 'checked' : '' ?>> Remove saved photo</label>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
    </div>
    <label class="verified-correction-note">
        <input type="checkbox" name="confirm_final" value="1" required <?= $confirmed ? 'checked' : '' ?>>
        <span><?= htmlspecialchars($warning) ?></span>
    </label>
    <div class="form-actions result-actions">
        <button class="btn" name="action" value="<?= $correctionMode ? 'correct' : 'publish' ?>"><?= $correctionMode ? 'Publish final correction' : 'Submit final results' ?></button>
        <?php if (!$correctionMode): ?><button class="btn secondary" name="action" value="draft" formnovalidate>Save as Draft</button><?php endif; ?>
        <a class="btn secondary" href="<?= app_url('admin/') ?>">Back to results desk</a>
    </div>
</form>
<?php endif; ?>
</div>
<?php page_foot(); ?>
