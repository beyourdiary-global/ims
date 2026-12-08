<?php

if (defined('ROOT')) {
    include_once ROOT . '/include/system_alert_common.php';
    // Follow-up entries saved here become real cases/rounds in the Follow Up List.
    include_once ROOT . '/include/customer_follow_up_common.php';
}

if (!function_exists('urlGetUserRecordLogPlatformFromCustomerColumn')) {
    /**
     * Maps the customer column a page is scoped to onto the follow-up platform key, so a
     * log entry can be tied to the same follow-up case the Follow Up List works with.
     */
    function urlGetUserRecordLogPlatformFromCustomerColumn($customerColumn)
    {
        $map = array(
            'shopee_cust_id' => 'shopee',
            'lazada_cust_id' => 'lazada',
            'facebook_cust_id' => 'facebook',
            'website_cust_id' => 'website',
            'cust_id' => 'customer_info',
        );
        $customerColumn = trim((string) $customerColumn);

        return isset($map[$customerColumn]) ? $map[$customerColumn] : '';
    }
}

if (!function_exists('urlGetUserRecordLogFollowUpCaseOptions')) {
    /**
     * Open follow-up cases for the customer this page is scoped to, used to let the user
     * say which case a follow-up entry belongs to instead of guessing.
     */
    function urlGetUserRecordLogFollowUpCaseOptions($connect, $context)
    {
        if (!function_exists('customerFollowUpFetchActiveCasesByCustomer')) {
            return array();
        }

        $platform = urlGetUserRecordLogPlatformFromCustomerColumn(isset($context['customer_column']) ? $context['customer_column'] : '');
        $customerId = (int) (isset($context['customer_id']) ? $context['customer_id'] : 0);
        if ($platform === '' || $customerId <= 0) {
            return array();
        }

        $options = array();
        foreach (customerFollowUpFetchActiveCasesByCustomer($connect, $platform, $customerId) as $caseRow) {
            $caseStatus = strtolower(trim((string) (isset($caseRow['current_status']) ? $caseRow['current_status'] : '')));
            if (in_array($caseStatus, array('done', 'lost', 'cancelled'), true)) {
                continue;
            }
            // Not filtered by assignee: scheduling a date here is open to whoever is on the
            // customer page, and the action log records who did it.

            $orderNo = trim((string) (isset($caseRow['order_no']) ? $caseRow['order_no'] : ''));
            $roundNo = (int) (isset($caseRow['current_round_no']) ? $caseRow['current_round_no'] : 1);
            $label = '#' . (int) $caseRow['id']
                . ' · ' . ($orderNo !== '' ? ('Order ' . $orderNo) : 'No order')
                . ' · Round ' . max(1, $roundNo);
            if ($caseStatus !== '') {
                $label .= ' · ' . ucwords($caseStatus);
            }

            $options[] = array(
                'id' => (int) $caseRow['id'],
                'label' => $label,
                'round' => max(1, $roundNo),
            );
        }

        return $options;
    }
}

if (!function_exists('urlGetPreviousFollowUpLogSnapshot')) {
    /**
     * The customer's most recent log entry that carried a follow-up date, so a new entry
     * can say what it rescheduled rather than only showing its own date. Returns the
     * date, the round and a short excerpt of that entry's message.
     */
    function urlGetPreviousFollowUpLogSnapshot($dbConnect, $tblName, $context, $excludeRecordId = 0)
    {
        $customerColumn = urlSanitizeUserRecordLogCustomerColumn(isset($context['customer_column']) ? $context['customer_column'] : '');
        $customerId = (int) (isset($context['customer_id']) ? $context['customer_id'] : 0);
        $excludeRecordId = (int) $excludeRecordId;

        if (!($dbConnect instanceof mysqli) || $customerColumn === '' || $customerId <= 0) {
            return array();
        }
        if (!urlUserRecordLogColumnExists($dbConnect, $tblName, 'next_follow_up_date')) {
            return array();
        }

        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName);
        $sql = "SELECT `content`, `next_follow_up_date`, `follow_up_times`
                FROM `" . $safeTable . "`
                WHERE `status` = 'A'
                  AND `" . $customerColumn . "` = " . $customerId . "
                  AND `next_follow_up_date` IS NOT NULL
                  AND `next_follow_up_date` <> ''
                  " . ($excludeRecordId > 0 ? ("AND `id` <> " . $excludeRecordId) : "") . "
                ORDER BY `created_at` DESC, `id` DESC
                LIMIT 1";

        $result = mysqli_query($dbConnect, $sql);
        if (!$result || mysqli_num_rows($result) === 0) {
            return array();
        }

        $row = mysqli_fetch_assoc($result);
        $message = urlGetUserRecordLogContentPlainText(isset($row['content']) ? $row['content'] : '');
        $message = trim(preg_replace('/\s+/', ' ', (string) $message));
        if (function_exists('mb_substr')) {
            if (mb_strlen($message, 'UTF-8') > 120) {
                $message = mb_substr($message, 0, 120, 'UTF-8') . '...';
            }
        } else if (strlen($message) > 120) {
            $message = substr($message, 0, 120) . '...';
        }

        return array(
            'next_follow_up_date' => trim((string) (isset($row['next_follow_up_date']) ? $row['next_follow_up_date'] : '')),
            'follow_up_round' => trim((string) (isset($row['follow_up_times']) ? $row['follow_up_times'] : '')),
            'message' => $message,
        );
    }
}

if (!function_exists('urlFindReusableFollowUpLogRow')) {
    /**
     * An entry already written for this follow-up round carrying the same message. Saving
     * the customer page form again with only the date or round changed is that follow-up
     * moving on, not a new note, so it updates this entry instead of adding another row.
     * A different message is a genuinely new note and gets its own entry.
     */
    function urlFindReusableFollowUpLogRow($dbConnect, $tblName, $context, $followUpId, $roundId, $content)
    {
        $followUpId = (int) $followUpId;
        $roundId = (int) $roundId;
        $customerColumn = urlSanitizeUserRecordLogCustomerColumn(isset($context['customer_column']) ? $context['customer_column'] : '');
        $customerId = (int) (isset($context['customer_id']) ? $context['customer_id'] : 0);

        if (!($dbConnect instanceof mysqli) || $followUpId <= 0 || $roundId <= 0 || $customerColumn === '' || $customerId <= 0) {
            return array();
        }
        if (!urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_id')
            || !urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_round_id')
        ) {
            return array();
        }

        $targetText = urlNormalizeFollowUpLogContentKey($content);
        if ($targetText === '') {
            return array();
        }

        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName);
        $sql = "SELECT `id`, `content`, `next_follow_up_date`, `follow_up_times`, `follow_up_day`
                FROM `" . $safeTable . "`
                WHERE `status` = 'A'
                  AND `" . $customerColumn . "` = " . $customerId . "
                  AND `follow_up_id` = " . $followUpId . "
                  AND `follow_up_round_id` = " . $roundId . "
                ORDER BY `id` DESC
                LIMIT 20";

        $result = mysqli_query($dbConnect, $sql);
        if (!$result) {
            return array();
        }

        while ($row = mysqli_fetch_assoc($result)) {
            if (urlNormalizeFollowUpLogContentKey(isset($row['content']) ? $row['content'] : '') === $targetText) {
                return $row;
            }
        }

        return array();
    }
}

if (!function_exists('urlNormalizeFollowUpLogContentKey')) {
    /**
     * Compares messages by their visible text, so formatting-only differences between two
     * saves of the same note do not read as a different note.
     */
    function urlNormalizeFollowUpLogContentKey($content)
    {
        $text = urlGetUserRecordLogContentPlainText((string) $content);

        return trim(preg_replace('/\s+/', ' ', (string) $text));
    }
}

if (!function_exists('urlAppendFollowUpLogHistory')) {
    /**
     * Adds one line to the entry's follow-up history and returns the encoded list, so the
     * reused entry keeps showing every state it has been through.
     */
    function urlAppendFollowUpLogHistory($dbConnect, $tblName, $logId, $historyEntry)
    {
        $historyEntries = array();

        if (urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_history')) {
            $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName);
            $result = mysqli_query($dbConnect, "SELECT `follow_up_history` FROM `" . $safeTable . "` WHERE `id` = " . (int) $logId . " LIMIT 1");
            if ($result && mysqli_num_rows($result) > 0) {
                $row = mysqli_fetch_assoc($result);
                $decoded = json_decode((string) (isset($row['follow_up_history']) ? $row['follow_up_history'] : ''), true);
                if (is_array($decoded)) {
                    $historyEntries = $decoded;
                }
            }
        }

        $historyEntries[] = $historyEntry;

        return (string) json_encode($historyEntries);
    }
}

if (!function_exists('urlBuildFollowUpLogChangeList')) {
    /**
     * The fields that actually moved between the stored entry and what is being saved,
     * each as from/to. Unchanged fields are left out so the one thing that changed is the
     * one thing the history shows.
     */
    function urlBuildFollowUpLogChangeList($existingRow, $newValues)
    {
        $labels = array(
            'next_follow_up_date' => 'Follow-Up Date',
            'follow_up_times' => 'Follow-Up Round',
            'follow_up_day' => 'Follow-Up Day',
        );

        $changes = array();
        foreach ($labels as $field => $label) {
            if (!array_key_exists($field, $newValues)) {
                continue;
            }

            $from = trim((string) (isset($existingRow[$field]) ? $existingRow[$field] : ''));
            $to = trim((string) $newValues[$field]);
            if ($from === $to) {
                continue;
            }

            $changes[] = array(
                'field' => $label,
                'from' => $from,
                'to' => $to,
            );
        }

        return $changes;
    }
}

if (!function_exists('urlRenderUserRecordLogFollowUpHistory')) {
    /**
     * Renders the entry's follow-up update history. Approving, rescheduling and the like
     * reuse one entry per round, so this is where the earlier states stay visible.
     */
    function urlRenderUserRecordLogFollowUpHistory($historyJson)
    {
        $historyJson = trim((string) $historyJson);
        if ($historyJson === '') {
            return '';
        }

        $historyEntries = json_decode($historyJson, true);
        if (!is_array($historyEntries) || empty($historyEntries)) {
            return '';
        }

        $rows = '';
        foreach ($historyEntries as $historyEntry) {
            if (!is_array($historyEntry)) {
                continue;
            }

            $line = '<div class="url-log-history-row">';
            $line .= '<div class="url-log-history-head">';
            $line .= '<span class="url-log-history-time">' . htmlspecialchars(trim((string) (isset($historyEntry['time']) ? $historyEntry['time'] : '')), ENT_QUOTES, 'UTF-8') . '</span> ';
            $line .= '<strong>' . htmlspecialchars(trim((string) (isset($historyEntry['action']) ? $historyEntry['action'] : '')), ENT_QUOTES, 'UTF-8') . '</strong>';

            $by = trim((string) (isset($historyEntry['by']) ? $historyEntry['by'] : ''));
            if ($by !== '') {
                $line .= ' <span class="url-log-history-by">(by ' . htmlspecialchars($by, ENT_QUOTES, 'UTF-8') . ')</span>';
            }
            $line .= '</div>';

            // from -> to, so the change reads at a glance instead of having to compare the
            // new state against the line above it.
            $changes = isset($historyEntry['changes']) && is_array($historyEntry['changes']) ? $historyEntry['changes'] : array();
            foreach ($changes as $change) {
                if (!is_array($change)) {
                    continue;
                }

                $from = trim((string) (isset($change['from']) ? $change['from'] : ''));
                $to = trim((string) (isset($change['to']) ? $change['to'] : ''));

                $line .= '<div class="url-log-history-change">';
                $line .= '<span class="url-log-history-field">' . htmlspecialchars(trim((string) (isset($change['field']) ? $change['field'] : '')), ENT_QUOTES, 'UTF-8') . '</span>';
                if ($from !== '') {
                    $line .= '<span class="url-log-history-from">' . htmlspecialchars($from, ENT_QUOTES, 'UTF-8') . '</span>';
                    $line .= '<span class="url-log-history-arrow">&rarr;</span>';
                }
                $line .= '<span class="url-log-history-to">' . htmlspecialchars($to !== '' ? $to : '-', ENT_QUOTES, 'UTF-8') . '</span>';
                $line .= '</div>';
            }

            // Context that has no before value to compare against, plus entries written
            // before changes were tracked. Kept plain so it does not compete with the
            // highlighted change above it.
            $detail = trim((string) (isset($historyEntry['detail']) ? $historyEntry['detail'] : ''));
            if ($detail !== '') {
                $detailClass = empty($changes) ? 'url-log-history-to' : 'url-log-history-detail';
                $line .= '<div class="url-log-history-change"><span class="' . $detailClass . '">' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</span></div>';
            }

            $line .= '</div>';
            $rows .= $line;
        }

        if ($rows === '') {
            return '';
        }

        return '    <div class="url-log-history"><div class="url-log-history-title">Follow-Up Update History</div>' . $rows . '</div>';
    }
}

if (!function_exists('urlBuildPreviousFollowUpSnapshotJson')) {
    /**
     * JSON describing the follow-up this entry is replacing, or '' when it is not a
     * reschedule: the entry carries no date, there was no earlier one, or it lands on the
     * same date and so changes nothing.
     */
    function urlBuildPreviousFollowUpSnapshotJson($dbConnect, $tblName, $context, $nextFollowUpDate, $excludeRecordId = 0)
    {
        $nextFollowUpDate = trim((string) $nextFollowUpDate);
        if ($nextFollowUpDate === '') {
            return '';
        }

        $previous = urlGetPreviousFollowUpLogSnapshot($dbConnect, $tblName, $context, $excludeRecordId);
        if (empty($previous) || trim((string) $previous['next_follow_up_date']) === '') {
            return '';
        }
        if (trim((string) $previous['next_follow_up_date']) === $nextFollowUpDate) {
            return '';
        }

        return (string) json_encode($previous);
    }
}

if (!function_exists('urlAppendFollowUpWarning')) {
    /**
     * Carries the follow-up module's warning (currently: the round was moved backwards)
     * into the save confirmation, so the person who did it is told straight away rather
     * than only the admins being notified.
     */
    function urlAppendFollowUpWarning($message, $followUpSync)
    {
        $warning = is_array($followUpSync) && isset($followUpSync['warning'])
            ? trim((string) $followUpSync['warning'])
            : '';

        return $warning !== '' ? ($message . ' ' . $warning) : $message;
    }
}

if (!function_exists('urlGetUserRecordLogCurrentFollowUpRound')) {
    /**
     * The round the customer's open follow-up case is on, so the form shows the real
     * number rather than an empty box the user has to guess at.
     */
    function urlGetUserRecordLogCurrentFollowUpRound($connect, $context)
    {
        if (!function_exists('customerFollowUpFetchOpenCaseByCustomer')) {
            return 0;
        }

        $platform = urlGetUserRecordLogPlatformFromCustomerColumn(isset($context['customer_column']) ? $context['customer_column'] : '');
        $customerId = (int) (isset($context['customer_id']) ? $context['customer_id'] : 0);
        if ($platform === '' || $customerId <= 0) {
            return 0;
        }

        $openCase = customerFollowUpFetchOpenCaseByCustomer($connect, $platform, $customerId);

        return !empty($openCase) ? max(1, (int) $openCase['current_round_no']) : 0;
    }
}

if (!function_exists('urlSyncUserRecordLogFollowUp')) {
    /**
     * Pushes a saved log entry's Next Follow-Up Date into the customer follow-up module
     * and returns array('follow_up_id' => int, 'round_id' => int, 'message' => string).
     * Returns zeroed ids (and no error) when the page is not customer-scoped or the entry
     * carries no follow-up date, which keeps plain notes behaving exactly as before.
     */
    function urlSyncUserRecordLogFollowUp($connect, $context, $data)
    {
        $empty = array('follow_up_id' => 0, 'round_id' => 0, 'message' => '', 'warning' => '');

        if (!function_exists('customerFollowUpSyncFromCustomerLog')) {
            return $empty;
        }

        $nextFollowUpDate = trim((string) (isset($data['next_follow_up_date']) ? $data['next_follow_up_date'] : ''));
        $followUpRound = trim((string) (isset($data['follow_up_round']) ? $data['follow_up_round'] : ''));
        if ($nextFollowUpDate === '' && $followUpRound === '') {
            return $empty;
        }

        $platform = urlGetUserRecordLogPlatformFromCustomerColumn(isset($context['customer_column']) ? $context['customer_column'] : '');
        $customerId = (int) (isset($context['customer_id']) ? $context['customer_id'] : 0);
        if ($platform === '' || $customerId <= 0) {
            return $empty;
        }

        return customerFollowUpSyncFromCustomerLog($connect, array(
            'platform' => $platform,
            'customer_id' => $customerId,
            'customer_name' => isset($context['customer_label']) ? $context['customer_label'] : '',
            'customer_username' => isset($context['customer_label']) ? $context['customer_label'] : '',
            'next_follow_up_date' => $nextFollowUpDate,
            'follow_up_round' => $followUpRound,
            'message_shortcut_id' => isset($data['message_shortcut_id']) ? (int) $data['message_shortcut_id'] : 0,
            'remark' => 'Scheduled from the customer page User Record Log.',
            'follow_up_id' => isset($data['follow_up_id']) ? (int) $data['follow_up_id'] : 0,
            'actor_user_id' => defined('USER_ID') ? (int) USER_ID : 0,
        ));
    }
}

if (!function_exists('urlServerLog')) {
    function urlServerLog($message, $context = array())
    {
        return;
    }
}

if (!function_exists('urlJsonResponse')) {
    function urlJsonResponse($payload)
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        header('Content-Type: application/json');
        echo json_encode($payload);
        exit;
    }
}

if (!function_exists('urlFallbackResponse')) {
    function urlFallbackResponse($message, $isSuccess, $returnUrl = '')
    {
        $target = trim((string) $returnUrl);
        if ($target === '') {
            $target = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : (string) $_SERVER['PHP_SELF'];
        }

        $notificationType = $isSuccess ? 'success' : 'error';
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Redirecting...</title></head><body><script>(function(){'
            . 'var message=' . json_encode((string) $message) . ';'
            . 'var target=' . json_encode($target) . ';'
            . 'var redirect=function(){window.location.href=target;};'
            . 'if(typeof window.showNotification==="function"){window.showNotification(message,' . json_encode($notificationType) . ');setTimeout(redirect,1200);return;}'
            . 'if(message){window.alert(message);}redirect();'
            . '})();</script></body></html>';
        exit;
    }
}

if (!function_exists('urlIsAjaxRequest')) {
    function urlIsAjaxRequest()
    {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            return true;
        }

        if (!empty($_SERVER['HTTP_ACCEPT']) && strpos((string) $_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
            return true;
        }

        return false;
    }
}

if (!function_exists('urlEsc')) {
    function urlEsc($conn, $val)
    {
        return mysqli_real_escape_string($conn, (string) $val);
    }
}

if (!function_exists('urlGetUserName')) {
    function urlGetUserName($connect, $uid)
    {
        static $cache = array();

        $uid = trim((string) $uid);
        if ($uid === '') {
            return '';
        }

        if (isset($cache[$uid])) {
            return $cache[$uid];
        }

        $safeUserTable = defined('USR_USER') ? USR_USER : 'user';
        $result = getData('name,username', "id='" . urlEsc($connect, $uid) . "'", 'LIMIT 1', $safeUserTable, $connect);
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            if (!empty($row['name'])) {
                $cache[$uid] = $row['name'];
                return $row['name'];
            }
            if (!empty($row['username'])) {
                $cache[$uid] = $row['username'];
                return $row['username'];
            }
        }

        $cache[$uid] = $uid;
        return $uid;
    }
}

if (!function_exists('urlWithin3Days')) {
    function urlWithin3Days($createdAt)
    {
        if (empty($createdAt)) {
            return false;
        }

        $createdTs = strtotime((string) $createdAt);
        if ($createdTs === false) {
            return false;
        }

        return (time() - $createdTs) <= (3 * 24 * 60 * 60);
    }
}

if (!function_exists('urlIsUserRecordLogSystemRecord')) {
    function urlIsUserRecordLogSystemRecord($row, $createdByDisplay = '')
    {
        if (is_array($row) && array_key_exists('is_system_record', $row) && $row['is_system_record'] !== null && trim((string) $row['is_system_record']) !== '') {
            return (int) $row['is_system_record'] === 1;
        }

        $createdBy = trim((string) $createdByDisplay);
        if ($createdBy === '' && is_array($row)) {
            $createdBy = trim((string) (isset($row['created_by']) ? $row['created_by'] : ''));
        }

        return strcasecmp($createdBy, 'SYSTEM') === 0;
    }
}

if (!function_exists('urlGetUserRecordLogTableName')) {
    function urlGetUserRecordLogTableName()
    {
        return defined('USER_RECORD_LOG') ? USER_RECORD_LOG : 'user_record_log';
    }
}

if (!function_exists('urlGetUserRecordLogCustomerColumn')) {
    function urlGetUserRecordLogCustomerColumn($dbConnect, $tblName, $preferredColumn = '')
    {
        static $cache = array();

        $allowedColumns = array('cust_id', 'shopee_cust_id', 'facebook_cust_id', 'website_cust_id', 'lazada_cust_id', 'urbanism_member_id');
        $preferredColumn = trim((string) $preferredColumn);
        if (!in_array($preferredColumn, $allowedColumns, true)) {
            $preferredColumn = '';
        }

        if (!($dbConnect instanceof mysqli)) {
            return $preferredColumn !== '' ? $preferredColumn : 'shopee_cust_id';
        }

        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName);
        if ($safeTable === '') {
            return $preferredColumn !== '' ? $preferredColumn : 'shopee_cust_id';
        }

        $cacheKey = spl_object_hash($dbConnect) . '|' . $safeTable . '|' . $preferredColumn;
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        $candidateColumns = array();
        if ($preferredColumn !== '') {
            $candidateColumns[] = $preferredColumn;
        }
        foreach ($allowedColumns as $allowedColumn) {
            if (!in_array($allowedColumn, $candidateColumns, true)) {
                $candidateColumns[] = $allowedColumn;
            }
        }

        foreach ($candidateColumns as $candidateColumn) {
            $columnRst = mysqli_query($dbConnect, "SHOW COLUMNS FROM `" . $safeTable . "` LIKE '" . $candidateColumn . "'");
            if ($columnRst && $columnRst->num_rows > 0) {
                $cache[$cacheKey] = $candidateColumn;
                return $candidateColumn;
            }
        }

        $legacyCustomerIdRst = mysqli_query($dbConnect, "SHOW COLUMNS FROM `" . $safeTable . "` LIKE 'customer_id'");
        if ($legacyCustomerIdRst && $legacyCustomerIdRst->num_rows > 0) {
            $cache[$cacheKey] = 'customer_id';
            return 'customer_id';
        }

        $legacyCustIdRst = mysqli_query($dbConnect, "SHOW COLUMNS FROM `" . $safeTable . "` LIKE 'cust_id'");
        if ($legacyCustIdRst && $legacyCustIdRst->num_rows > 0) {
            $cache[$cacheKey] = 'cust_id';
            return 'cust_id';
        }

        $fallbackColumn = $preferredColumn !== '' ? $preferredColumn : 'shopee_cust_id';
        $cache[$cacheKey] = $fallbackColumn;
        return $fallbackColumn;
    }
}

if (!function_exists('urlSanitizeUserRecordLogCustomerColumn')) {
    function urlSanitizeUserRecordLogCustomerColumn($column)
    {
        $column = trim((string) $column);
        $allowedColumns = array('cust_id', 'shopee_cust_id', 'facebook_cust_id', 'website_cust_id', 'lazada_cust_id', 'urbanism_member_id');
        if (in_array($column, $allowedColumns, true)) {
            return $column;
        }

        return '';
    }
}

if (!function_exists('urlGetUserRecordLogUploadWebDir')) {
    function urlGetUserRecordLogUploadWebDir()
    {
        $imgServer = defined('img_server') ? img_server : '';
        return trim((string) $imgServer, '/') . '/user_record_log/';
    }
}

if (!function_exists('urlEncodeAttachmentPathForUrl')) {
    function urlEncodeAttachmentPathForUrl($path)
    {
        $path = trim(str_replace('\\', '/', (string) $path), '/');
        if ($path === '') {
            return '';
        }

        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        if (empty($segments)) {
            return '';
        }

        return implode('/', array_map('rawurlencode', $segments));
    }
}

if (!function_exists('urlBuildUserRecordLogAttachmentUrl')) {
    function urlBuildUserRecordLogAttachmentUrl($attachmentValue, $uploadWebDir = '')
    {
        $attachmentValue = trim(str_replace('\\', '/', (string) $attachmentValue));
        if ($attachmentValue === '' || !defined('SITEURL')) {
            return '';
        }

        if (preg_match('#^https?://#i', $attachmentValue)) {
            return $attachmentValue;
        }

        $normalizedPath = ltrim($attachmentValue, '/');
        if (strpos($normalizedPath, '/') === false) {
            $normalizedPath = trim((string) $uploadWebDir, '/\\') . '/' . $normalizedPath;
        }

        $encodedPath = urlEncodeAttachmentPathForUrl($normalizedPath);
        if ($encodedPath === '') {
            return '';
        }

        return rtrim((string) SITEURL, '/') . '/' . $encodedPath;
    }
}

if (!function_exists('urlUserRecordLogColumnExists')) {
    function urlUserRecordLogColumnExists($dbConnect, $tblName, $columnName)
    {
        static $cache = array();

        if (!($dbConnect instanceof mysqli)) {
            return false;
        }

        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName);
        $safeColumn = preg_replace('/[^A-Za-z0-9_]/', '', (string) $columnName);
        if ($safeTable === '' || $safeColumn === '') {
            return false;
        }

        $cacheKey = spl_object_hash($dbConnect) . '|' . $safeTable . '|' . $safeColumn;
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        $result = mysqli_query($dbConnect, "SHOW COLUMNS FROM `" . $safeTable . "` LIKE '" . $safeColumn . "'");
        $cache[$cacheKey] = ($result && $result->num_rows > 0);
        return $cache[$cacheKey];
    }
}

if (!function_exists('urlNormalizeUserRecordLogDateValue')) {
    function urlNormalizeUserRecordLogDateValue($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        $dateParts = explode('-', $value);
        if (count($dateParts) !== 3) {
            return '';
        }

        $year = (int) $dateParts[0];
        $month = (int) $dateParts[1];
        $day = (int) $dateParts[2];
        if (!checkdate($month, $day, $year)) {
            return '';
        }

        return $value;
    }
}

if (!function_exists('urlNormalizeUserRecordLogShortText')) {
    function urlNormalizeUserRecordLogShortText($value, $maxLength = 255)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $maxLength = (int) $maxLength;
        if ($maxLength < 1) {
            $maxLength = 255;
        }

        if (function_exists('mb_substr')) {
            return trim((string) mb_substr($value, 0, $maxLength, 'UTF-8'));
        }

        return trim((string) substr($value, 0, $maxLength));
    }
}

if (!function_exists('urlNormalizeUserRecordLogPlainText')) {
    function urlNormalizeUserRecordLogPlainText($value, $maxLength = 5000)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = preg_replace("/\r\n|\r/", "\n", $value);
        $maxLength = (int) $maxLength;
        if ($maxLength < 1) {
            $maxLength = 5000;
        }

        if (function_exists('mb_substr')) {
            return trim((string) mb_substr($value, 0, $maxLength, 'UTF-8'));
        }

        return trim((string) substr($value, 0, $maxLength));
    }
}

if (!function_exists('urlRenderUserRecordLogPlainTextHtml')) {
    function urlRenderUserRecordLogPlainTextHtml($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        return nl2br(htmlspecialchars($value, ENT_QUOTES, 'UTF-8'));
    }
}

if (!function_exists('urlGetUserRecordLogAttachmentsColumnName')) {
    function urlGetUserRecordLogAttachmentsColumnName()
    {
        return 'attachments';
    }
}

if (!function_exists('urlNormalizeUserRecordLogAttachmentList')) {
    function urlNormalizeUserRecordLogAttachmentList($attachments)
    {
        $normalized = array();
        $seen = array();
        $values = is_array($attachments) ? $attachments : array($attachments);

        foreach ($values as $value) {
            $value = trim(str_replace('\\', '/', (string) $value));
            if ($value === '') {
                continue;
            }

            if (!isset($seen[$value])) {
                $normalized[] = $value;
                $seen[$value] = true;
            }
        }

        return $normalized;
    }
}

if (!function_exists('urlDecodeUserRecordLogAttachmentList')) {
    function urlDecodeUserRecordLogAttachmentList($attachmentValue, $attachmentsValue = '')
    {
        $attachments = array();
        $attachmentsValue = trim((string) $attachmentsValue);
        if ($attachmentsValue !== '') {
            $decoded = json_decode($attachmentsValue, true);
            if (is_array($decoded)) {
                $attachments = $decoded;
            }
        }

        $attachmentValue = trim((string) $attachmentValue);
        if (empty($attachments) && $attachmentValue !== '') {
            $decodedAttachment = json_decode($attachmentValue, true);
            if (is_array($decodedAttachment)) {
                $attachments = $decodedAttachment;
            } else {
                $attachments[] = $attachmentValue;
            }
        }

        return urlNormalizeUserRecordLogAttachmentList($attachments);
    }
}

if (!function_exists('urlDecodeUserRecordLogAttachmentSequence')) {
    function urlDecodeUserRecordLogAttachmentSequence($attachmentValue, $attachmentSequenceValue = '')
    {
        $attachments = urlDecodeUserRecordLogAttachmentList($attachmentValue);
        $sequence = urlDecodeUserRecordLogAttachmentList('', $attachmentSequenceValue);
        if (empty($sequence)) {
            return $attachments;
        }

        $ordered = array();
        $remainingAttachments = array();
        foreach ($attachments as $attachment) {
            $remainingAttachments[$attachment] = true;
        }

        foreach ($sequence as $attachment) {
            if (isset($remainingAttachments[$attachment])) {
                $ordered[] = $attachment;
                unset($remainingAttachments[$attachment]);
            }
        }

        foreach ($attachments as $attachment) {
            if (isset($remainingAttachments[$attachment])) {
                $ordered[] = $attachment;
            }
        }

        return $ordered;
    }
}

if (!function_exists('urlEncodeUserRecordLogAttachmentList')) {
    function urlEncodeUserRecordLogAttachmentList($attachments)
    {
        return json_encode(urlNormalizeUserRecordLogAttachmentList($attachments));
    }
}

if (!function_exists('urlEncodeUserRecordLogAttachmentColumnValue')) {
    function urlEncodeUserRecordLogAttachmentColumnValue($attachments)
    {
        $attachments = urlNormalizeUserRecordLogAttachmentList($attachments);
        if (empty($attachments)) {
            return '';
        }

        if (count($attachments) === 1) {
            return (string) $attachments[0];
        }

        return json_encode($attachments);
    }
}

if (!function_exists('urlGetPrimaryUserRecordLogAttachment')) {
    function urlGetPrimaryUserRecordLogAttachment($attachments)
    {
        $attachments = urlNormalizeUserRecordLogAttachmentList($attachments);
        return !empty($attachments) ? (string) $attachments[0] : '';
    }
}

if (!function_exists('urlUserRecordLogHasAttachments')) {
    function urlUserRecordLogHasAttachments($attachmentValue, $attachmentsValue = '')
    {
        return !empty(urlDecodeUserRecordLogAttachmentList($attachmentValue, $attachmentsValue));
    }
}

if (!function_exists('urlGetUserRecordLogAttachmentExtension')) {
    function urlGetUserRecordLogAttachmentExtension($attachmentPath)
    {
        $cleanPath = trim((string) $attachmentPath);
        if ($cleanPath === '') {
            return '';
        }

        return strtolower((string) pathinfo($cleanPath, PATHINFO_EXTENSION));
    }
}

if (!function_exists('urlIsImageUserRecordLogAttachment')) {
    function urlIsImageUserRecordLogAttachment($attachmentPath)
    {
        $ext = urlGetUserRecordLogAttachmentExtension($attachmentPath);
        return in_array($ext, array('png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg'), true);
    }
}

if (!function_exists('urlBuildUserRecordLogAttachmentPreviewGrid')) {
    function urlBuildUserRecordLogAttachmentPreviewGrid($attachments, $uploadWebDir = '')
    {
        $attachments = urlNormalizeUserRecordLogAttachmentList($attachments);
        if (empty($attachments)) {
            return '';
        }

        $items = array();
        foreach ($attachments as $attachmentIndex => $attachment) {
            $href = urlBuildUserRecordLogAttachmentUrl($attachment, $uploadWebDir);
            if ($href === '') {
                continue;
            }

            $safeHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
            $safeFile = htmlspecialchars((string) $attachment, ENT_QUOTES, 'UTF-8');
            $fileLabel = basename(str_replace('\\', '/', (string) $attachment));
            $safeLabel = htmlspecialchars((string) $fileLabel, ENT_QUOTES, 'UTF-8');

            if (urlIsImageUserRecordLogAttachment($attachment)) {
                $items[] = '<button type="button" class="url-attachment-thumb url-view-attachment-btn" data-url="' . $safeHref . '" data-file="' . $safeFile . '" data-index="' . (int) $attachmentIndex . '" aria-label="Preview attachment ' . $safeLabel . '">'
                    . '<span class="url-attachment-sequence">' . ((int) $attachmentIndex + 1) . '</span>'
                    . '<img src="' . $safeHref . '" alt="' . $safeLabel . '">'
                    . '</button>';
                continue;
            }

            $ext = strtoupper(urlGetUserRecordLogAttachmentExtension($attachment));
            if ($ext === '') {
                $ext = 'FILE';
            }

            $items[] = '<button type="button" class="url-attachment-thumb url-attachment-thumb-file url-view-attachment-btn" data-url="' . $safeHref . '" data-file="' . $safeFile . '" data-index="' . (int) $attachmentIndex . '" aria-label="Preview attachment ' . $safeLabel . '">'
                . '<span class="url-attachment-sequence">' . ((int) $attachmentIndex + 1) . '</span>'
                . '<span class="url-attachment-file-ext">' . htmlspecialchars($ext, ENT_QUOTES, 'UTF-8') . '</span>'
                . '<span class="url-attachment-file-name">' . $safeLabel . '</span>'
                . '</button>';
        }

        if (empty($items)) {
            return '';
        }

        return '<div class="url-attachment-preview-grid">' . implode('', $items) . '</div>';
    }
}

if (!function_exists('urlLooksLikeUserRecordLogHtml')) {
    function urlLooksLikeUserRecordLogHtml($content)
    {
        return preg_match('/<\s*(p|br|div|span|strong|b|em|i|u|ul|ol|li|blockquote|h[1-4])\b/i', (string) $content) === 1;
    }
}

if (!function_exists('urlSanitizeUserRecordLogHtmlNode')) {
    function urlSanitizeUserRecordLogHtmlNode($node, $allowedTags)
    {
        if (!($node instanceof DOMNode)) {
            return;
        }

        $children = array();
        foreach ($node->childNodes as $childNode) {
            $children[] = $childNode;
        }

        foreach ($children as $childNode) {
            if ($childNode->nodeType === XML_ELEMENT_NODE) {
                $tagName = strtolower((string) $childNode->nodeName);
                if (!in_array($tagName, $allowedTags, true)) {
                    while ($childNode->firstChild) {
                        $node->insertBefore($childNode->firstChild, $childNode);
                    }
                    $node->removeChild($childNode);
                    continue;
                }

                while ($childNode->attributes && $childNode->attributes->length > 0) {
                    $childNode->removeAttributeNode($childNode->attributes->item(0));
                }
            }

            urlSanitizeUserRecordLogHtmlNode($childNode, $allowedTags);
        }
    }
}

if (!function_exists('urlSanitizeUserRecordLogHtml')) {
    function urlSanitizeUserRecordLogHtml($content)
    {
        $content = trim((string) $content);
        if ($content === '') {
            return '';
        }

        $allowedTags = array('p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'blockquote', 'span', 'div', 'h1', 'h2', 'h3', 'h4');

        if (!class_exists('DOMDocument')) {
            return preg_replace('/\r\n|\r|\n/', '<br>', htmlspecialchars(strip_tags($content), ENT_QUOTES, 'UTF-8'));
        }

        $previousUseInternalErrors = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $html = '<!DOCTYPE html><html><body>' . $content . '</body></html>';
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        $body = $dom->getElementsByTagName('body')->item(0);

        if ($body instanceof DOMNode) {
            urlSanitizeUserRecordLogHtmlNode($body, $allowedTags);

            $sanitized = '';
            foreach ($body->childNodes as $childNode) {
                $sanitized .= $dom->saveHTML($childNode);
            }

            libxml_clear_errors();
            libxml_use_internal_errors($previousUseInternalErrors);
            return trim((string) $sanitized);
        }

        libxml_clear_errors();
        libxml_use_internal_errors($previousUseInternalErrors);
        return preg_replace('/\r\n|\r|\n/', '<br>', htmlspecialchars(strip_tags($content), ENT_QUOTES, 'UTF-8'));
    }
}

if (!function_exists('urlNormalizeSubmittedUserRecordLogContent')) {
    function urlNormalizeSubmittedUserRecordLogContent($content)
    {
        $content = trim((string) $content);
        if ($content === '') {
            return '';
        }

        if (urlLooksLikeUserRecordLogHtml($content)) {
            return urlSanitizeUserRecordLogHtml($content);
        }

        return preg_replace('/\r\n|\r|\n/', '<br>', htmlspecialchars($content, ENT_QUOTES, 'UTF-8'));
    }
}

if (!function_exists('urlGetUserRecordLogContentPlainText')) {
    function urlGetUserRecordLogContentPlainText($content)
    {
        return trim(html_entity_decode(strip_tags((string) $content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}

if (!function_exists('urlRenderUserRecordLogContentHtml')) {
    function urlRenderUserRecordLogContentHtml($content)
    {
        $content = (string) $content;
        if (trim($content) === '') {
            return '';
        }

        if (urlLooksLikeUserRecordLogHtml($content)) {
            return urlSanitizeUserRecordLogHtml($content);
        }

        return preg_replace('/\r\n|\r|\n/', '<br>', htmlspecialchars($content, ENT_QUOTES, 'UTF-8'));
    }
}

if (!function_exists('urlBuildUserRecordLogCopyHtml')) {
    function urlBuildUserRecordLogCopyHtml($displayNo, $auditMetaText, $summary, $content, $attachments = array(), $uploadWebDir = '', $followUpFields = array())
    {
        $summary = trim((string) $summary);
        $content = trim((string) $content);
        $auditMetaText = trim((string) $auditMetaText);
        $attachments = urlNormalizeUserRecordLogAttachmentList($attachments);

        $parts = array();
        $parts[] = '<div>';
        $parts[] = '<div><strong>#' . (int) $displayNo . '</strong>';
        if ($auditMetaText !== '') {
            $parts[] = ' <span>' . htmlspecialchars($auditMetaText, ENT_QUOTES, 'UTF-8') . '</span>';
        }
        $parts[] = '</div>';

        if ($summary !== '') {
            $parts[] = '<div style="margin-top:12px;"><strong>Summary:</strong><div style="margin-top:6px;">' . urlRenderUserRecordLogContentHtml($summary) . '</div></div>';
        }

        $parts[] = '<div style="margin-top:12px;"><strong>Content:</strong><div style="margin-top:6px;">' . urlRenderUserRecordLogContentHtml($content) . '</div></div>';

        if (!empty($attachments)) {
            $attachmentItems = array();
            foreach ($attachments as $attachment) {
                $href = urlBuildUserRecordLogAttachmentUrl($attachment, $uploadWebDir);
                $label = basename(str_replace('\\', '/', (string) $attachment));
                if ($href !== '') {
                    $attachmentItems[] = '<li><a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></li>';
                } else {
                    $attachmentItems[] = '<li>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</li>';
                }
            }

            if (!empty($attachmentItems)) {
                $parts[] = '<div style="margin-top:12px;"><strong>Attachment:</strong><ul style="margin:6px 0 0 18px; padding:0;">' . implode('', $attachmentItems) . '</ul></div>';
            }
        }

        if (!empty($followUpFields) && is_array($followUpFields)) {
            $followUpItems = array();
            foreach ($followUpFields as $label => $value) {
                $label = trim((string) $label);
                $value = trim((string) $value);
                if ($label === '' || $value === '') {
                    continue;
                }

                $followUpItems[] = '<div><strong>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . ':</strong> ' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</div>';
            }

            if (!empty($followUpItems)) {
                $parts[] = '<div style="margin-top:12px;">' . implode('', $followUpItems) . '</div>';
            }
        }

        $parts[] = '</div>';

        return implode('', $parts);
    }
}

if (!function_exists('urlBuildUserRecordLogCopyText')) {
    function urlBuildUserRecordLogCopyText($displayNo, $auditMetaText, $summary, $content, $attachments = array(), $uploadWebDir = '', $followUpFields = array())
    {
        $lines = array();
        $summary = trim((string) $summary);
        $content = trim((string) $content);
        $auditMetaText = trim((string) $auditMetaText);
        $attachments = urlNormalizeUserRecordLogAttachmentList($attachments);

        $headerLine = '#' . (int) $displayNo;
        if ($auditMetaText !== '') {
            $headerLine .= ' ' . $auditMetaText;
        }
        $lines[] = $headerLine;

        if ($summary !== '') {
            $lines[] = '';
            $lines[] = 'Summary:';
            $lines[] = urlGetUserRecordLogContentPlainText($summary);
        }

        $lines[] = '';
        $lines[] = 'Content:';
        $lines[] = urlGetUserRecordLogContentPlainText($content);

        if (!empty($attachments)) {
            $lines[] = '';
            $lines[] = 'Attachment:';
            foreach ($attachments as $attachment) {
                $href = urlBuildUserRecordLogAttachmentUrl($attachment, $uploadWebDir);
                $label = basename(str_replace('\\', '/', (string) $attachment));
                $lines[] = $href !== '' ? ($label . ': ' . $href) : $label;
            }
        }

        if (!empty($followUpFields) && is_array($followUpFields)) {
            $hasFollowUpValue = false;
            foreach ($followUpFields as $value) {
                if (trim((string) $value) !== '') {
                    $hasFollowUpValue = true;
                    break;
                }
            }

            if ($hasFollowUpValue) {
                $lines[] = '';
                foreach ($followUpFields as $label => $value) {
                    $label = trim((string) $label);
                    $value = trim((string) $value);
                    if ($label === '' || $value === '') {
                        continue;
                    }

                    $lines[] = $label . ': ' . $value;
                }
            }
        }

        return trim(implode("\n", $lines));
    }
}

if (!function_exists('urlEnsureUserRecordLogUploadDirectory')) {
    function urlEnsureUserRecordLogUploadDirectory()
    {
        $rootDir = defined('ROOT') ? ROOT : (isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : dirname(__DIR__));
        $uploadWebDir = urlGetUserRecordLogUploadWebDir();
        $uploadDir = rtrim((string) $rootDir, '\\/') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $uploadWebDir);

        if (!file_exists($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                error_log('Failed to create upload directory: ' . $uploadDir);
            }
        }

        return array(
            'upload_web_dir' => $uploadWebDir,
            'upload_dir' => $uploadDir,
        );
    }
}

if (!function_exists('urlFetchShopeeCustomerRow')) {
    function urlFetchShopeeCustomerRow($financeConnect, $customerId)
    {
        $customerId = (int) $customerId;
        if ($customerId <= 0) {
            return array();
        }

        $tblName = defined('SHOPEE_CUST_INFO') ? SHOPEE_CUST_INFO : 'shopee_customer_info';
        $result = getData('*', "id='" . $customerId . "'", 'LIMIT 1', $tblName, $financeConnect);
        if ($result && $result->num_rows > 0) {
            return $result->fetch_assoc();
        }

        return array();
    }
}

if (!function_exists('urlGetShopeeCustomerLabel')) {
    function urlGetShopeeCustomerLabel($customerRow, $customerId = 0)
    {
        if (!empty($customerRow['buyer_username'])) {
            return (string) $customerRow['buyer_username'];
        }

        $customerId = (int) $customerId;
        return $customerId > 0 ? ('Customer #' . $customerId) : '';
    }
}

if (!function_exists('urlResolveUserRecordLogContext')) {
    function urlResolveUserRecordLogContext($connect, $financeConnect, $options = array())
    {
        $customerId = 0;
        if (array_key_exists('customer_id', $options)) {
            $customerId = (int) $options['customer_id'];
        } else if (isset($_REQUEST['customer_id'])) {
            $customerId = (int) $_REQUEST['customer_id'];
        }

        $returnUrl = isset($options['return_url']) ? trim((string) $options['return_url']) : '';
        if ($returnUrl === '' && isset($_REQUEST['return_url'])) {
            $returnUrl = trim((string) $_REQUEST['return_url']);
        }
        if ($returnUrl === '') {
            $returnUrl = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/users/user_record_log.php';
        }

        $ajaxUrl = isset($options['ajax_url']) ? trim((string) $options['ajax_url']) : (rtrim((string) $GLOBALS['SITEURL'], '/') . '/users/user_record_log.php');
        $customerLabel = isset($options['customer_label']) ? trim((string) $options['customer_label']) : '';
        $customerColumn = '';
        if (isset($options['customer_column'])) {
            $customerColumn = urlSanitizeUserRecordLogCustomerColumn($options['customer_column']);
        } else if (isset($_REQUEST['customer_column'])) {
            $customerColumn = urlSanitizeUserRecordLogCustomerColumn($_REQUEST['customer_column']);
        }
        $customerOnly = isset($options['customer_only']) ? (bool) $options['customer_only'] : ($customerId > 0);
        $customerRow = array();
        $customerLookupConnect = isset($options['customer_lookup_connect']) && ($options['customer_lookup_connect'] instanceof mysqli)
            ? $options['customer_lookup_connect']
            : $financeConnect;

        if ($customerId > 0 && $customerLabel === '' && $customerLookupConnect instanceof mysqli) {
            $customerRow = urlFetchShopeeCustomerRow($customerLookupConnect, $customerId);
            if (!empty($customerRow) && $customerLabel === '') {
                $customerLabel = urlGetShopeeCustomerLabel($customerRow, $customerId);
            }
        }

        if ($customerId > 0 && $customerLabel === '') {
            $customerLabel = 'Customer #' . $customerId;
        }

        return array(
            'customer_id' => $customerId,
            'customer_label' => $customerLabel,
            'customer_column' => $customerColumn,
            'customer_row' => $customerRow,
            'return_url' => $returnUrl,
            'ajax_url' => $ajaxUrl,
            'customer_only' => $customerOnly,
        );
    }
}

if (!function_exists('urlGetLatestUserRecordLogSummary')) {
    function urlGetLatestUserRecordLogSummary($dbConnect, $tblName, $context = array())
    {
        if (!($dbConnect instanceof mysqli)) {
            return '';
        }

        if (!urlUserRecordLogColumnExists($dbConnect, $tblName, 'summary')) {
            return '';
        }

        $customerId = isset($context['customer_id']) ? (int) $context['customer_id'] : 0;
        $customerOnly = !empty($context['customer_only']);
        $customerColumn = isset($context['customer_column']) ? trim((string) $context['customer_column']) : '';
        if ($customerColumn === '') {
            $customerColumn = 'cust_id';
        }

        $where = array("status='A'");
        if ($customerId > 0) {
            $where[] = "`" . preg_replace('/[^A-Za-z0-9_]/', '', $customerColumn) . "`='" . (int) $customerId . "'";
        } else if ($customerOnly) {
            return '';
        } else {
            return '';
        }

        // 任务5：tag 类变更（log_type='tag'）不是真正的客户备注，Summary 框只取真正的
        // 客户备注行，避免 tag 行（即便带了 summary）干扰「最新 summary」判定。
        $logTypeColResult3 = mysqli_query($dbConnect, "SHOW COLUMNS FROM `" . preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName) . "` LIKE 'log_type'");
        if ($logTypeColResult3 && $logTypeColResult3->num_rows > 0) {
            $where[] = "(log_type IS NULL OR log_type <> 'tag')";
        }

        // 任务3 补全修复：display 与 carry-forward 取「最新一条非空 summary」而非「最新一条」。
        // 否则 fix 前 follow-up 自动写入的空系统行会一直是 updated_at 最大那条，把框顶空；
        // 原 4c06f87 只防「新增不再丢」，修不了已存在的空行。跳过空 summary 即可显示最近
        // 一条真正有内容的 summary（不依赖 is_system_record 列，该列生产库尚未建）。
        $where[] = "(summary IS NOT NULL AND summary <> '')";

        $sql = "SELECT `summary`
                FROM `" . preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName) . "`
                WHERE " . implode(' AND ', $where) . "
                ORDER BY `updated_at` DESC, `id` DESC
                LIMIT 1";
        $result = mysqli_query($dbConnect, $sql);
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return isset($row['summary']) ? trim((string) $row['summary']) : '';
        }

        return '';
    }
}

if (!function_exists('urlGetCustomerSummaryTableName')) {
    function urlGetCustomerSummaryTableName()
    {
        return defined('CUSTOMER_RECORD_SUMMARY') ? (string) CUSTOMER_RECORD_SUMMARY : 'customer_record_summary';
    }
}

if (!function_exists('urlEnsureCustomerSummaryTable')) {
    /**
     * One row per customer for the Summary box.
     *
     * The summary used to be a column on user_record_log carried forward from row to row,
     * so reading and writing it both meant guessing which row currently owned the value.
     * Every new kind of row (a tag change, a follow-up sync) could take that role without
     * anyone noticing, and the box would go blank while the save still reported success.
     * Keeping the value on its own row removes the guess; creating the table on first use
     * means a skipped migration cannot break the box either.
     */
    function urlEnsureCustomerSummaryTable($dbConnect)
    {
        static $ready = array();

        if (!($dbConnect instanceof mysqli)) {
            return false;
        }

        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', urlGetCustomerSummaryTableName());
        if ($safeTable === '') {
            return false;
        }

        $cacheKey = spl_object_hash($dbConnect) . '|' . $safeTable;
        if (array_key_exists($cacheKey, $ready)) {
            return $ready[$cacheKey];
        }

        $existsRst = mysqli_query($dbConnect, "SHOW TABLES LIKE '" . $safeTable . "'");
        if ($existsRst && $existsRst->num_rows > 0) {
            $ready[$cacheKey] = true;
            return true;
        }

        $createSql = "CREATE TABLE IF NOT EXISTS `" . $safeTable . "` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `customer_column` VARCHAR(32) NOT NULL,
            `customer_id` INT NOT NULL,
            `summary` LONGTEXT DEFAULT NULL,
            `created_by` VARCHAR(64) DEFAULT NULL,
            `created_at` DATETIME DEFAULT NULL,
            `updated_by` VARCHAR(64) DEFAULT NULL,
            `updated_at` DATETIME DEFAULT NULL,
            UNIQUE KEY `uniq_customer_summary` (`customer_column`, `customer_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $ready[$cacheKey] = (bool) @mysqli_query($dbConnect, $createSql);
        return $ready[$cacheKey];
    }
}

if (!function_exists('urlGetCustomerSummaryColumn')) {
    function urlGetCustomerSummaryColumn($context)
    {
        $column = isset($context['customer_column']) ? trim((string) $context['customer_column']) : '';
        $column = preg_replace('/[^A-Za-z0-9_]/', '', $column);
        return $column !== '' ? $column : 'cust_id';
    }
}

if (!function_exists('urlGetLatestUserRecordLogSummaryAnyRow')) {
    /**
     * Only used when the summary row is first created: the old save wrote onto hidden tag
     * rows, so the newest non-empty summary anywhere is the closest thing to "the text
     * the user last typed".
     */
    function urlGetLatestUserRecordLogSummaryAnyRow($dbConnect, $tblName, $context = array())
    {
        if (!($dbConnect instanceof mysqli)) {
            return '';
        }

        $customerId = isset($context['customer_id']) ? (int) $context['customer_id'] : 0;
        if ($customerId <= 0) {
            return '';
        }

        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName);
        $safeColumn = urlGetCustomerSummaryColumn($context);
        $sql = "SELECT `summary` FROM `" . $safeTable . "`
                WHERE `status`='A' AND `" . $safeColumn . "`='" . $customerId . "'
                  AND `summary` IS NOT NULL AND `summary` <> ''
                ORDER BY `updated_at` DESC, `id` DESC
                LIMIT 1";
        $rst = mysqli_query($dbConnect, $sql);
        if ($rst && $rst->num_rows > 0) {
            $row = $rst->fetch_assoc();
            return isset($row['summary']) ? trim((string) $row['summary']) : '';
        }

        return '';
    }
}

if (!function_exists('urlGetCustomerSummary')) {
    function urlGetCustomerSummary($dbConnect, $tblName, $context = array())
    {
        $customerId = isset($context['customer_id']) ? (int) $context['customer_id'] : 0;
        if ($customerId <= 0 || !urlEnsureCustomerSummaryTable($dbConnect)) {
            return urlGetLatestUserRecordLogSummary($dbConnect, $tblName, $context);
        }

        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', urlGetCustomerSummaryTableName());
        $safeColumn = urlGetCustomerSummaryColumn($context);
        $rst = mysqli_query($dbConnect, "SELECT `summary` FROM `" . $safeTable . "` WHERE `customer_column`='" . urlEsc($dbConnect, $safeColumn) . "' AND `customer_id`='" . $customerId . "' LIMIT 1");
        if ($rst && $rst->num_rows > 0) {
            $row = $rst->fetch_assoc();
            return isset($row['summary']) ? trim((string) $row['summary']) : '';
        }

        // First read after the switch: adopt whatever the old logic was showing, and when
        // that is empty also look at rows the box never displayed, so text the old save
        // stranded on a hidden tag row is not lost.
        $seed = urlGetLatestUserRecordLogSummary($dbConnect, $tblName, $context);
        if ($seed === '') {
            $seed = urlGetLatestUserRecordLogSummaryAnyRow($dbConnect, $tblName, $context);
        }
        if ($seed !== '') {
            @mysqli_query($dbConnect, "INSERT IGNORE INTO `" . $safeTable . "` (`customer_column`, `customer_id`, `summary`, `created_at`, `updated_at`) VALUES ('" . urlEsc($dbConnect, $safeColumn) . "', '" . $customerId . "', '" . urlEsc($dbConnect, $seed) . "', NOW(), NOW())");
        }

        return $seed;
    }
}

if (!function_exists('urlSaveCustomerSummary')) {
    function urlSaveCustomerSummary($dbConnect, $tblName, $context, $summary)
    {
        $result = array('ok' => false, 'old' => '', 'sql' => '');
        $customerId = isset($context['customer_id']) ? (int) $context['customer_id'] : 0;
        if ($customerId <= 0 || !urlEnsureCustomerSummaryTable($dbConnect)) {
            return $result;
        }

        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', urlGetCustomerSummaryTableName());
        $safeColumn = urlGetCustomerSummaryColumn($context);
        $actor = defined('USER_ID') ? (string) USER_ID : '';

        $result['old'] = urlGetCustomerSummary($dbConnect, $tblName, $context);
        // An empty summary is stored as NULL on purpose: the row still exists, so the box
        // reads back empty instead of falling through to an older row's text.
        $valueSql = ($summary !== '') ? ("'" . urlEsc($dbConnect, $summary) . "'") : 'NULL';
        $result['sql'] = "INSERT INTO `" . $safeTable . "` (`customer_column`, `customer_id`, `summary`, `created_by`, `created_at`, `updated_by`, `updated_at`)
            VALUES ('" . urlEsc($dbConnect, $safeColumn) . "', '" . $customerId . "', " . $valueSql . ", '" . urlEsc($dbConnect, $actor) . "', NOW(), '" . urlEsc($dbConnect, $actor) . "', NOW())
            ON DUPLICATE KEY UPDATE `summary`=" . $valueSql . ", `updated_by`='" . urlEsc($dbConnect, $actor) . "', `updated_at`=NOW()";
        $result['ok'] = (bool) mysqli_query($dbConnect, $result['sql']);

        return $result;
    }
}

if (!function_exists('urlSaveCustomerSummaryLegacy')) {
    /**
     * Fallback for databases where the summary row cannot be created (no CREATE
     * permission). Writes the newest visible log row, which is how the box worked
     * before it got a row of its own.
     */
    function urlSaveCustomerSummaryLegacy($dbConnect, $tblName, $context, $summary, &$saveResult)
    {
        $customerId = isset($context['customer_id']) ? (int) $context['customer_id'] : 0;
        $customerColumn = urlGetCustomerSummaryColumn($context);
        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName);
        if ($customerId <= 0 || $safeTable === '' || !urlUserRecordLogColumnExists($dbConnect, $tblName, 'summary')) {
            return false;
        }

        $saveResult['old'] = urlGetLatestUserRecordLogSummary($dbConnect, $tblName, $context);

        $where = "`status`='A' AND `" . $customerColumn . "`='" . $customerId . "'";
        $logTypeColRst = mysqli_query($dbConnect, "SHOW COLUMNS FROM `" . $safeTable . "` LIKE 'log_type'");
        if ($logTypeColRst && $logTypeColRst->num_rows > 0) {
            $where .= " AND (log_type IS NULL OR log_type <> 'tag')";
        }

        $valueSql = ($summary !== '') ? ("'" . urlEsc($dbConnect, $summary) . "'") : 'NULL';
        $actor = defined('USER_ID') ? (string) USER_ID : '';
        $latestRst = mysqli_query($dbConnect, "SELECT `id` FROM `" . $safeTable . "` WHERE " . $where . " ORDER BY `updated_at` DESC, `id` DESC LIMIT 1");

        if ($latestRst && $latestRst->num_rows > 0) {
            $latestRow = $latestRst->fetch_assoc();
            $sql = "UPDATE `" . $safeTable . "` SET `summary`=" . $valueSql . ", `updated_by`='" . urlEsc($dbConnect, $actor) . "', `updated_at`=NOW() WHERE `id`='" . (int) $latestRow['id'] . "'";
        } else {
            $sql = "INSERT INTO `" . $safeTable . "` (`" . $customerColumn . "`, `content`, `summary`, `created_by`, `created_at`, `updated_by`, `updated_at`, `status`) VALUES ('" . $customerId . "', '', " . $valueSql . ", '" . urlEsc($dbConnect, $actor) . "', NOW(), '" . urlEsc($dbConnect, $actor) . "', NOW(), 'A')";
        }

        $saveResult['sql'] = $sql;
        return (bool) mysqli_query($dbConnect, $sql);
    }
}

if (!function_exists('urlGetUserRecordLogMessageShortcutOptions')) {
    function urlGetUserRecordLogMessageShortcutOptions($dbConnect)
    {
        $rows = array();
        if (!($dbConnect instanceof mysqli) || !defined('MESSAGE_SHORTCUTS')) {
            return $rows;
        }

        $tableName = preg_replace('/[^A-Za-z0-9_]/', '', (string) MESSAGE_SHORTCUTS);
        if ($tableName === '') {
            return $rows;
        }

        $where = '';
        if (function_exists('urlUserRecordLogTableHasColumn') && urlUserRecordLogTableHasColumn($dbConnect, $tableName, 'status')) {
            $where = " WHERE `status` = 'A'";
        }

        $sql = "SELECT `id`, `shortcuts_tag`, `shortcuts_message`
                FROM `" . $tableName . "`" . $where . "
                ORDER BY `shortcuts_tag` ASC, `id` ASC";
        $result = mysqli_query($dbConnect, $sql);
        if (!$result) {
            return $rows;
        }

        while ($row = $result->fetch_assoc()) {
            $shortcutId = isset($row['id']) ? (int) $row['id'] : 0;
            if ($shortcutId <= 0) {
                continue;
            }

            $label = trim((string) (isset($row['shortcuts_tag']) ? $row['shortcuts_tag'] : ''));
            if ($label === '') {
                $label = 'Shortcut #' . $shortcutId;
            }

            $rows[] = array(
                'id' => $shortcutId,
                'label' => $label,
                'message_html' => urlRenderUserRecordLogContentHtml(isset($row['shortcuts_message']) ? (string) $row['shortcuts_message'] : ''),
            );
        }

        return $rows;
    }
}

if (!function_exists('urlGetUserRecordLogMessageShortcutById')) {
    function urlGetUserRecordLogMessageShortcutById($dbConnect, $shortcutId)
    {
        $shortcutId = (int) $shortcutId;
        if (!($dbConnect instanceof mysqli) || !defined('MESSAGE_SHORTCUTS') || $shortcutId <= 0) {
            return array();
        }

        $result = getData('id,shortcuts_tag,shortcuts_message', "id='" . $shortcutId . "'", 'LIMIT 1', MESSAGE_SHORTCUTS, $dbConnect);
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $label = trim((string) (isset($row['shortcuts_tag']) ? $row['shortcuts_tag'] : ''));
            if ($label === '') {
                $label = 'Shortcut #' . $shortcutId;
            }

            return array(
                'id' => $shortcutId,
                'label' => $label,
                'message_html' => urlRenderUserRecordLogContentHtml(isset($row['shortcuts_message']) ? (string) $row['shortcuts_message'] : ''),
            );
        }

        return array();
    }
}

if (!function_exists('urlBuildListHtml')) {
    function urlBuildListHtml($connect, $financeConnect, $tblName, $context = array())
    {
        $dbConnect = $financeConnect instanceof mysqli ? $financeConnect : $connect;
        $uploadWebDir = urlGetUserRecordLogUploadWebDir();
        $approvalRecordId = isset($context['approval_record_id']) ? (int) $context['approval_record_id'] : 0;
        $approvalPanelHtml = isset($context['approval_panel_html']) ? trim((string) $context['approval_panel_html']) : '';
        $approvalActionUrl = isset($context['approval_action_url']) ? trim((string) $context['approval_action_url']) : '';
        if ($approvalActionUrl === '') {
            $approvalActionUrl = rtrim((string) $GLOBALS['SITEURL'], '/') . '/users/user_record_log.php';
        }
        $keyword = trim((string) post('keyword'));
        $filterDate = trim((string) post('filter_date'));
        $filterUser = trim((string) post('filter_user'));
        $filterAttachment = trim((string) post('filter_attachment'));
        $page = (int) post('page');
        $pageSize = (int) post('page_size');
        $customerId = isset($context['customer_id']) ? (int) $context['customer_id'] : 0;
        $customerColumn = isset($context['customer_column']) ? trim((string) $context['customer_column']) : 'cust_id';
        if ($customerColumn === '') {
            $customerColumn = 'cust_id';
        }
        $customerOnly = !empty($context['customer_only']);

        if ($page < 1) {
            $page = 1;
        }

        $allowedPageSizes = array(10, 25, 50, 100, -1);
        if (!in_array($pageSize, $allowedPageSizes, true)) {
            $pageSize = 10;
        }

        $where = array("status='A'");
        if ($customerId > 0) {
            $where[] = $customerColumn . "='" . $customerId . "'";
        } else if ($customerOnly) {
            return array(
                'count' => 0,
                'total' => 0,
                'page' => 1,
                'page_size' => $pageSize,
                'total_pages' => 1,
                'html' => '<div class="alert alert-secondary">No records / No results found</div>'
            );
        }
        $where[] = "(IFNULL(content,'') <> '' OR IFNULL(attachment,'') <> '')";

        // 任务5：tag 类变更（log_type='tag'）只保留在 DB、不在客户页列表显示。
        $logTypeColResult2 = mysqli_query($dbConnect, "SHOW COLUMNS FROM `" . preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName) . "` LIKE 'log_type'");
        if ($logTypeColResult2 && $logTypeColResult2->num_rows > 0) {
            $where[] = "(log_type IS NULL OR log_type <> 'tag')";
        }

        if ($keyword !== '') {
            $where[] = "content LIKE '%" . urlEsc($dbConnect, $keyword) . "%'";
        }
        if ($filterDate !== '') {
            $where[] = "DATE(created_at)='" . urlEsc($dbConnect, $filterDate) . "'";
        }
        if ($filterUser !== '') {
            $where[] = "created_by='" . urlEsc($dbConnect, $filterUser) . "'";
        }
        if ($filterAttachment === 'Y') {
            $where[] = "IFNULL(attachment,'') <> ''";
        } else if ($filterAttachment === 'N') {
            $where[] = "IFNULL(attachment,'') = ''";
        }

        $whereSql = implode(' AND ', $where);
        $countSql = "SELECT COUNT(*) AS total_count FROM " . $tblName . " WHERE " . $whereSql;
        $countRst = mysqli_query($dbConnect, $countSql);
        $totalCount = 0;
        if ($countRst && $countRst->num_rows > 0) {
            $countRow = $countRst->fetch_assoc();
            $totalCount = isset($countRow['total_count']) ? (int) $countRow['total_count'] : 0;
        }

        if ($totalCount <= 0) {
            return array(
                'count' => 0,
                'total' => 0,
                'page' => 1,
                'page_size' => $pageSize,
                'total_pages' => 1,
                'html' => '<div class="alert alert-secondary">No records / No results found</div>'
            );
        }

        $approvalTargetPage = 1;
        if ($approvalRecordId > 0 && $approvalPanelHtml !== '' && $pageSize !== -1 && $page <= 1) {
            $targetRecordSql = "SELECT created_at FROM " . $tblName . " WHERE id='" . $approvalRecordId . "' AND status='A' LIMIT 1";
            $targetRecordResult = mysqli_query($dbConnect, $targetRecordSql);
            if ($targetRecordResult && $targetRecordResult->num_rows > 0) {
                $targetRecordRow = $targetRecordResult->fetch_assoc();
                $targetCreatedAt = trim((string) (isset($targetRecordRow['created_at']) ? $targetRecordRow['created_at'] : ''));
                $targetRankWhere = $whereSql;
                if ($targetCreatedAt !== '') {
                    $safeTargetCreatedAt = urlEsc($dbConnect, $targetCreatedAt);
                    $targetRankWhere .= " AND (created_at > '" . $safeTargetCreatedAt . "' OR (created_at='" . $safeTargetCreatedAt . "' AND id >= '" . $approvalRecordId . "'))";
                } else {
                    $targetRankWhere .= " AND id >= '" . $approvalRecordId . "'";
                }

                $targetRankSql = "SELECT COUNT(*) AS target_position FROM " . $tblName . " WHERE " . $targetRankWhere;
                $targetRankResult = mysqli_query($dbConnect, $targetRankSql);
                if ($targetRankResult && $targetRankResult->num_rows > 0) {
                    $targetRankRow = $targetRankResult->fetch_assoc();
                    $targetPosition = isset($targetRankRow['target_position']) ? (int) $targetRankRow['target_position'] : 0;
                    if ($targetPosition > 0) {
                        $approvalTargetPage = (int) ceil($targetPosition / $pageSize);
                    }
                }
            }
        }

        if ($pageSize === -1) {
            $page = 1;
            $totalPages = 1;
            $offset = 0;
            $effectivePageSize = $totalCount;
            $sql = "SELECT * FROM " . $tblName . " WHERE " . $whereSql . " ORDER BY created_at DESC, id DESC";
        } else {
            $totalPages = (int) ceil($totalCount / $pageSize);
            if ($totalPages < 1) {
                $totalPages = 1;
            }
            if ($page <= 1 && $approvalTargetPage > 1 && $approvalTargetPage <= $totalPages) {
                $page = $approvalTargetPage;
            }
            if ($page > $totalPages) {
                $page = $totalPages;
            }

            $offset = ($page - 1) * $pageSize;
            $effectivePageSize = $pageSize;
            $sql = "SELECT * FROM " . $tblName . " WHERE " . $whereSql . " ORDER BY created_at DESC, id DESC LIMIT " . $pageSize . " OFFSET " . $offset;
        }
        $result = mysqli_query($dbConnect, $sql);
        if (!$result || $result->num_rows === 0) {
            return array(
                'count' => 0,
                'total' => $totalCount,
                'page' => $page,
                'page_size' => $pageSize,
                'total_pages' => $totalPages,
                'html' => '<div class="alert alert-secondary">No records / No results found</div>'
            );
        }

        $html = '';
        $displayNo = $offset + 1;
        $count = 0;
        while ($row = $result->fetch_assoc()) {
            $count++;
            $recordId = isset($row['id']) ? (int) $row['id'] : 0;
            $content = isset($row['content']) ? $row['content'] : '';
            $attachment = isset($row['attachment']) ? $row['attachment'] : '';
            $attachmentSequence = isset($row['attachment_sequence']) ? $row['attachment_sequence'] : '';
            $attachmentList = urlDecodeUserRecordLogAttachmentSequence($attachment, $attachmentSequence);
            $summary = isset($row['summary']) ? trim((string) $row['summary']) : '';
            $messageShortcutId = isset($row['message_shortcut_id']) ? (int) $row['message_shortcut_id'] : 0;
            $nextFollowUpDate = isset($row['next_follow_up_date']) ? trim((string) $row['next_follow_up_date']) : '';
            $followUpTimes = isset($row['follow_up_times']) ? trim((string) $row['follow_up_times']) : '';
            $followUpDay = isset($row['follow_up_day']) ? trim((string) $row['follow_up_day']) : '';
            $createdAt = isset($row['created_at']) ? $row['created_at'] : '';
            $updatedAt = isset($row['updated_at']) ? $row['updated_at'] : '';
            $createdBy = urlGetUserName($connect, isset($row['created_by']) ? $row['created_by'] : '');
            $updatedBy = urlGetUserName($connect, isset($row['updated_by']) ? $row['updated_by'] : '');
            $isSystemRecord = urlIsUserRecordLogSystemRecord($row, $createdBy);
            $canEdit = urlWithin3Days($createdAt);
            $editBtn = '';
            $deleteBtn = '<button type="button" class="btn btn-sm btn-rounded btn-danger url-delete-btn" data-id="' . $recordId . '" title="Delete User Log">Delete</button>';
            $systemRecordBtn = '<button type="button" class="btn btn-sm btn-rounded ' . ($isSystemRecord ? 'btn-outline-secondary' : 'btn-outline-primary') . ' url-system-record-btn" data-id="' . $recordId . '" data-system-state="' . ($isSystemRecord ? '0' : '1') . '" title="' . ($isSystemRecord ? 'Unmark System Record' : 'Mark as System Record') . '">' . ($isSystemRecord ? 'Unmark System' : 'Mark as System') . '</button>';

            if ($canEdit) {
                $editBtn = '<button type="button" class="btn btn-sm btn-rounded btn-warning url-edit-btn" data-id="' . $recordId . '">Edit User Log</button>';
            }

            $isSameAuditInfo = (
                trim((string) $createdAt) === trim((string) $updatedAt) &&
                trim((string) $createdBy) === trim((string) $updatedBy)
            );

            $createdMeta = 'Created: ' . htmlspecialchars((string) $createdAt, ENT_QUOTES, 'UTF-8') . ' by ' . htmlspecialchars((string) $createdBy, ENT_QUOTES, 'UTF-8');
            $updatedMeta = 'Updated: ' . htmlspecialchars((string) $updatedAt, ENT_QUOTES, 'UTF-8') . ' by ' . htmlspecialchars((string) $updatedBy, ENT_QUOTES, 'UTF-8');
            $createdMetaText = 'Created: ' . trim((string) $createdAt) . ' by ' . trim((string) $createdBy);
            $updatedMetaText = 'Updated: ' . trim((string) $updatedAt) . ' by ' . trim((string) $updatedBy);
            $auditMeta = $createdMeta;
            $auditMetaText = $createdMetaText;
            if (!$isSameAuditInfo && trim((string) $updatedAt) !== '') {
                $auditMeta .= ' <span class="url-meta-sep">|</span> ' . $updatedMeta;
                $auditMetaText .= ' | ' . $updatedMetaText;
            }

            $attachmentPreviewHtml = urlBuildUserRecordLogAttachmentPreviewGrid($attachmentList, $uploadWebDir);
            $followUpMetaItems = array();
            $followUpCopyFields = array();
            $linkedFollowUpId = isset($row['follow_up_id']) ? (int) $row['follow_up_id'] : 0;

            // Follow-up entries all show the same four fields, blanks included, so the meta
            // line does not change shape from one entry to the next. A plain note carries
            // none of this and keeps its line off entirely.
            $hasFollowUpMeta = ($nextFollowUpDate !== '' || $followUpTimes !== '' || $followUpDay !== '' || $linkedFollowUpId > 0);
            if ($hasFollowUpMeta) {
                $followUpMetaItems[] = '<span><strong>Next Follow-Up Date:</strong> ' . htmlspecialchars($nextFollowUpDate !== '' ? $nextFollowUpDate : '-', ENT_QUOTES, 'UTF-8') . '</span>';
                $followUpCopyFields['Next Follow-Up Date'] = $nextFollowUpDate !== '' ? $nextFollowUpDate : '-';

                $followUpMetaItems[] = '<span><strong>Follow-Up Round:</strong> ' . htmlspecialchars($followUpTimes !== '' ? $followUpTimes : '-', ENT_QUOTES, 'UTF-8') . '</span>';
                $followUpCopyFields['Follow-Up Round'] = $followUpTimes !== '' ? $followUpTimes : '-';

                $followUpMetaItems[] = '<span><strong>Follow-Up Day:</strong> ' . htmlspecialchars($followUpDay !== '' ? $followUpDay : '-', ENT_QUOTES, 'UTF-8') . '</span>';
                $followUpCopyFields['Follow-Up Day'] = $followUpDay !== '' ? $followUpDay : '-';

                // When this entry is tied to a follow-up case, link straight to it so the
                // customer page and the Follow Up List stay one follow-up, not two.
                if ($linkedFollowUpId > 0) {
                    $linkedRoundId = isset($row['follow_up_round_id']) ? (int) $row['follow_up_round_id'] : 0;
                    $followUpListUrl = rtrim((string) (isset($GLOBALS['SITEURL']) ? $GLOBALS['SITEURL'] : ''), '/')
                        . '/customer/customer_follow_up_list.php?follow_up_id=' . $linkedFollowUpId
                        . ($linkedRoundId > 0 ? ('&round_id=' . $linkedRoundId) : '');
                    $followUpMetaItems[] = '<span><strong>Follow-Up Case:</strong> <a href="'
                        . htmlspecialchars($followUpListUrl, ENT_QUOTES, 'UTF-8')
                        . '" target="_blank" rel="noopener">#' . $linkedFollowUpId . '</a></span>';
                    $followUpCopyFields['Follow-Up Case'] = '#' . $linkedFollowUpId;
                } else {
                    $followUpMetaItems[] = '<span><strong>Follow-Up Case:</strong> -</span>';
                    $followUpCopyFields['Follow-Up Case'] = '-';
                }
            }

            // Say outright that this entry rescheduled an earlier follow-up, and what that
            // follow-up was, so the change is readable here and not only in the Follow Up
            // List's action log.
            $previousFollowUpInfo = array();
            $rescheduleHtml = '';
            if (isset($row['previous_follow_up_info']) && trim((string) $row['previous_follow_up_info']) !== '') {
                $decodedPreviousInfo = json_decode((string) $row['previous_follow_up_info'], true);
                if (is_array($decodedPreviousInfo)) {
                    $previousFollowUpInfo = $decodedPreviousInfo;
                }
            }
            if (!empty($previousFollowUpInfo)) {
                $previousDate = trim((string) (isset($previousFollowUpInfo['next_follow_up_date']) ? $previousFollowUpInfo['next_follow_up_date'] : ''));
                $previousRound = trim((string) (isset($previousFollowUpInfo['follow_up_round']) ? $previousFollowUpInfo['follow_up_round'] : ''));
                $previousMessage = trim((string) (isset($previousFollowUpInfo['message']) ? $previousFollowUpInfo['message'] : ''));

                $rescheduleText = 'Rescheduled from ' . $previousDate;
                if ($previousRound !== '') {
                    $rescheduleText .= ' (Round ' . $previousRound . ')';
                }
                $rescheduleText .= ' to ' . $nextFollowUpDate;

                $rescheduleHtml = '<div class="url-log-reschedule-note"><strong>' . htmlspecialchars($rescheduleText, ENT_QUOTES, 'UTF-8') . '</strong>';
                if ($previousMessage !== '') {
                    $rescheduleHtml .= '<div class="url-log-reschedule-previous">Previous message: ' . htmlspecialchars($previousMessage, ENT_QUOTES, 'UTF-8') . '</div>';
                }
                $rescheduleHtml .= '</div>';

                $followUpCopyFields['Rescheduled'] = $rescheduleText;
                if ($previousMessage !== '') {
                    $followUpCopyFields['Previous Message'] = $previousMessage;
                }
            }

            $copyHtml = urlBuildUserRecordLogCopyHtml($displayNo, $auditMetaText, $summary, $content, $attachmentList, $uploadWebDir, $followUpCopyFields);
            $copyText = urlBuildUserRecordLogCopyText($displayNo, $auditMetaText, $summary, $content, $attachmentList, $uploadWebDir, $followUpCopyFields);

            $rowClass = ($count % 2 === 1) ? ' url-row-odd' : ' url-row-even';
            if ($isSystemRecord) {
                $rowClass .= ' url-system-record';
            }
            $html .= '<div class="card mb-3 url-log-row' . $rowClass . '" data-record-id="' . $recordId . '">';
            $html .= '  <div class="card-header">';
            $html .= '    <div class="d-flex justify-content-between align-items-center gap-2">';
            $html .= '      <div><strong>#' . $displayNo . '</strong> <span class="ms-2 text-muted small">' . $auditMeta . '</span></div>';
            if ($isSystemRecord) {
                $html .= '      <i class="fa-solid fa-file-waveform fa-xl url-system-record-icon" title="System record" aria-label="System record"></i>';
            }
            $html .= '    </div>';
            $html .= '    <div class="d-flex align-items-center gap-2 mt-2">';
            $html .= '      <button type="button" class="btn btn-sm btn-rounded btn-secondary url-copy-btn" title="Copy User Log">Copy</button>';
            $html .= '      <button type="button" class="btn btn-sm btn-rounded btn-info text-white url-toggle-btn" data-target="url-body-' . $recordId . '">Collapse/Expand</button>';
            $html .= $editBtn;
            $html .= $systemRecordBtn;
            $html .= $deleteBtn;
            $html .= '    </div>';
            $html .= '  </div>';
            $html .= '  <div id="url-body-' . $recordId . '" class="card-body">';
            $html .= '    <div class="url-content-row d-flex justify-content-between align-items-start gap-2 flex-wrap">';
            $html .= '      <div class="mb-0 url-log-content-wrap">';
            if ($summary !== '') {
                $html .= '      <div class="mb-3"><strong>Summary:</strong><div class="url-log-summary mt-2">' . urlRenderUserRecordLogContentHtml($summary) . '</div></div>';
            }
            $html .= '      <strong>Content:</strong><div class="url-log-content mt-2">' . urlRenderUserRecordLogContentHtml($content) . '</div></div>';
            if ($attachmentPreviewHtml !== '') {
                $html .= '      <div class="url-attachment-action ms-auto"><div class="url-attachment-title">Attachment</div>' . $attachmentPreviewHtml . '</div>';
            }
            $html .= '    </div>';
            if (!empty($followUpMetaItems)) {
                $html .= '    <div class="url-log-extra-fields mt-3">' . implode('<span class="url-log-extra-sep">|</span>', $followUpMetaItems) . '</div>';
            }
            if (isset($rescheduleHtml) && $rescheduleHtml !== '') {
                $html .= '    ' . $rescheduleHtml;
            }
            // An entry is reused as the follow-up moves on, so list every update it has
            // been through rather than leaving only the latest state visible.
            $html .= urlRenderUserRecordLogFollowUpHistory(isset($row['follow_up_history']) ? $row['follow_up_history'] : '');
            $html .= '    <textarea class="url-edit-summary d-none">' . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') . '</textarea>';
            $html .= '    <input type="hidden" class="url-edit-message-shortcut-id" value="' . $messageShortcutId . '">';
            $html .= '    <textarea class="url-copy-html d-none">' . htmlspecialchars($copyHtml, ENT_QUOTES, 'UTF-8') . '</textarea>';
            $html .= '    <textarea class="url-copy-text d-none">' . htmlspecialchars($copyText, ENT_QUOTES, 'UTF-8') . '</textarea>';
            $html .= '    <textarea class="url-edit-content d-none">' . htmlspecialchars(urlRenderUserRecordLogContentHtml($content), ENT_QUOTES, 'UTF-8') . '</textarea>';
            $html .= '    <textarea class="url-edit-attachments d-none">' . htmlspecialchars(urlEncodeUserRecordLogAttachmentList($attachmentList), ENT_QUOTES, 'UTF-8') . '</textarea>';
            $html .= '    <input type="hidden" class="url-edit-next-follow-up-date" value="' . htmlspecialchars($nextFollowUpDate, ENT_QUOTES, 'UTF-8') . '">';
            $html .= '    <input type="hidden" class="url-edit-follow-up-times" value="' . htmlspecialchars($followUpTimes, ENT_QUOTES, 'UTF-8') . '">';
            $html .= '    <input type="hidden" class="url-edit-follow-up-day" value="' . htmlspecialchars($followUpDay, ENT_QUOTES, 'UTF-8') . '">';
            $html .= '    <input type="hidden" class="url-edit-follow-up-id" value="' . $linkedFollowUpId . '">';
            $html .= '  </div>';

            if ($approvalRecordId > 0 && $approvalRecordId === $recordId && $approvalPanelHtml !== '') {
                $html .= '<div class="user-record-log-approval-panel">';
                $html .= '<form method="post" action="' . htmlspecialchars($approvalActionUrl, ENT_QUOTES, 'UTF-8') . '">';
                $html .= $approvalPanelHtml;
                $html .= '</form>';
                $html .= '</div>';
            }

            $html .= '</div>';

            $displayNo++;
        }

        return array(
            'count' => $count,
            'total' => $totalCount,
            'page' => $page,
            'page_size' => $pageSize,
            'effective_page_size' => $effectivePageSize,
            'total_pages' => $totalPages,
            'html' => $html,
        );
    }
}

if (!function_exists('urlHandleUserRecordLogRequest')) {
    function urlHandleUserRecordLogRequest($connect, $financeConnect, $options = array())
    {
        $tblName = isset($options['table_name']) ? $options['table_name'] : urlGetUserRecordLogTableName();
        $pageTitle = isset($options['page_title']) ? (string) $options['page_title'] : 'User Record Log';
        $dbConnect = $connect instanceof mysqli ? $connect : $financeConnect;
        $requestedCustomerColumn = '';
        if (isset($options['customer_column'])) {
            $requestedCustomerColumn = urlSanitizeUserRecordLogCustomerColumn($options['customer_column']);
        } else if (isset($_REQUEST['customer_column'])) {
            $requestedCustomerColumn = urlSanitizeUserRecordLogCustomerColumn($_REQUEST['customer_column']);
        }
        $customerColumn = urlGetUserRecordLogCustomerColumn($dbConnect, $tblName, $requestedCustomerColumn);
        $context = urlResolveUserRecordLogContext($connect, $financeConnect, $options);
        $context['customer_column'] = $customerColumn;
        $uploadMeta = urlEnsureUserRecordLogUploadDirectory();
        $uploadDir = $uploadMeta['upload_dir'];
        $urlAction = '';
        $urlIsFallback = false;

        if (post('url_action') !== '') {
            $urlAction = trim((string) post('url_action'));
        } else if ($_SERVER['REQUEST_METHOD'] === 'POST' && filter_has_var(INPUT_POST, 'content')) {
            $urlAction = 'save';
            $urlIsFallback = true;
        }

        if ($urlAction === 'save' && !$urlIsFallback && !urlIsAjaxRequest()) {
            $urlIsFallback = true;
        }

        if ($urlAction === '') {
            return $context;
        }

        if ($urlAction === 'list') {
            $approvalMode = post('approval_mode') === '1';
            $approvalRequestId = (int) post('approval_request_id');
            $approvalRecordId = (int) post('id');
            $approvalActionUrl = trim((string) post('return_url'));
            if ($approvalMode && $approvalActionUrl !== '') {
                $context['approval_action_url'] = $approvalActionUrl;
            }
            if ($approvalMode && $approvalRequestId > 0 && $approvalRecordId > 0 && function_exists('orderDeleteApprovalReadRequest')) {
                $approvalRequestRow = orderDeleteApprovalReadRequest($connect, $approvalRequestId);
                if (
                    !empty($approvalRequestRow) &&
                    function_exists('orderDeleteApprovalCanUserAccessRequestView') &&
                    orderDeleteApprovalCanUserAccessRequestView($approvalRequestRow, 'user_record_log', $approvalRecordId, (int) USER_ID, $connect) &&
                    function_exists('orderDeleteApprovalRenderDecisionPanel')
                ) {
                    $context['approval_record_id'] = $approvalRecordId;
                    $context['approval_panel_html'] = orderDeleteApprovalRenderDecisionPanel(
                        $connect,
                        $approvalRequestRow,
                        'user_record_log',
                        $approvalRecordId,
                        (int) USER_ID
                    );
                }
            }
            $payload = urlBuildListHtml($connect, $dbConnect, $tblName, $context);
            urlJsonResponse(array(
                'ok' => 1,
                'count' => isset($payload['count']) ? (int) $payload['count'] : 0,
                'total' => isset($payload['total']) ? (int) $payload['total'] : 0,
                'page' => isset($payload['page']) ? (int) $payload['page'] : 1,
                'page_size' => isset($payload['page_size']) ? (int) $payload['page_size'] : 10,
                'effective_page_size' => isset($payload['effective_page_size']) ? (int) $payload['effective_page_size'] : 10,
                'total_pages' => isset($payload['total_pages']) ? (int) $payload['total_pages'] : 1,
                'html' => isset($payload['html']) ? $payload['html'] : ''
            ));
        }

        if ($urlAction === 'toggle_system_record') {
            $recordId = (int) post('record_id');
            $requestedState = trim((string) post('system_state'));
            $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName);
            if ($recordId <= 0 || $safeTable === '' || !in_array($requestedState, array('0', '1'), true)) {
                urlJsonResponse(array('ok' => 0, 'message' => 'Invalid user record log system-record action.'));
            }

            if (!urlUserRecordLogColumnExists($dbConnect, $safeTable, 'is_system_record')) {
                urlJsonResponse(array('ok' => 0, 'message' => 'System record action is not ready yet. Please run insert_table.php first.'));
            }

            $recordResult = getData('*', "id='" . $recordId . "' AND status='A'", 'LIMIT 1', $safeTable, $dbConnect);
            if (!$recordResult || $recordResult->num_rows === 0) {
                urlJsonResponse(array('ok' => 0, 'message' => 'User record log was not found.'));
            }

            $recordRow = $recordResult->fetch_assoc();
            $recordCustomerId = isset($recordRow[$customerColumn]) ? (int) $recordRow[$customerColumn] : 0;
            if (!empty($context['customer_only']) && (int) $context['customer_id'] !== $recordCustomerId) {
                urlJsonResponse(array('ok' => 0, 'message' => 'User record log was not found.'));
            }

            $oldState = urlIsUserRecordLogSystemRecord($recordRow);
            $newState = $requestedState === '1';
            $sql = "UPDATE `" . $safeTable . "` SET `is_system_record`='" . ($newState ? '1' : '0') . "', `updated_by`='" . urlEsc($dbConnect, USER_ID) . "', `updated_at`=NOW() WHERE `id`='" . $recordId . "' AND `status`='A' LIMIT 1";
            $ok = mysqli_query($dbConnect, $sql);
            if (!$ok) {
                urlJsonResponse(array('ok' => 0, 'message' => 'Failed to update system record status.'));
            }

            $actionText = $newState ? 'marked User Record Log #' . $recordId . ' as a system record.' : 'unmarked User Record Log #' . $recordId . ' as a system record.';
            audit_log(array(
                'log_act' => 'Edit',
                'cdate' => $GLOBALS['cdate'],
                'ctime' => $GLOBALS['ctime'],
                'uid' => USER_ID,
                'cby' => USER_ID,
                'query_rec' => $sql,
                'query_table' => $safeTable,
                'oldval' => $oldState ? '1' : '0',
                'changes' => $newState ? '1' : '0',
                'newval' => $newState ? '1' : '0',
                'act_msg' => USER_NAME . ' ' . $actionText,
                'page' => $pageTitle,
                'connect' => $connect,
            ));

            urlJsonResponse(array(
                'ok' => 1,
                'message' => $newState ? 'User record log marked as a system record.' : 'User record log unmarked as a system record.',
            ));
        }

        if ($urlAction === 'delete') {
            $recordId = (int) post('record_id');
            $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tblName);
            if ($recordId <= 0 || $safeTable === '') {
                urlJsonResponse(array('ok' => 0, 'message' => 'Invalid user record log.'));
            }

            $recordResult = getData('*', "id='" . $recordId . "' AND status='A'", 'LIMIT 1', $safeTable, $dbConnect);
            if (!$recordResult || $recordResult->num_rows === 0) {
                urlJsonResponse(array('ok' => 0, 'message' => 'User record log was not found.'));
            }

            $recordRow = $recordResult->fetch_assoc();
            $recordCustomerId = isset($recordRow[$customerColumn]) ? (int) $recordRow[$customerColumn] : 0;
            if (!empty($context['customer_only']) && (int) $context['customer_id'] !== $recordCustomerId) {
                urlJsonResponse(array('ok' => 0, 'message' => 'User record log was not found.'));
            }

            $customerLabel = '';
            if ($recordCustomerId > 0 && (int) $context['customer_id'] === $recordCustomerId) {
                $customerLabel = trim((string) (isset($context['customer_label']) ? $context['customer_label'] : ''));
            }
            if ($customerLabel === '' && $recordCustomerId > 0) {
                $customerLookupConnect = isset($options['customer_lookup_connect']) && ($options['customer_lookup_connect'] instanceof mysqli)
                    ? $options['customer_lookup_connect']
                    : $dbConnect;
                $customerRow = urlFetchShopeeCustomerRow($customerLookupConnect, $recordCustomerId);
                $customerLabel = urlGetShopeeCustomerLabel($customerRow, $recordCustomerId);
            }
            $sourceOrderLabel = '#' . $recordId;
            if ($customerLabel !== '') {
                $sourceOrderLabel .= ' for customer ' . $customerLabel;
            }

            $deleteConfig = array(
                'data_connect' => $dbConnect,
                'audit_connect' => $connect,
                'table_name' => $safeTable,
                'page_title' => $pageTitle,
                'fallback_data_id' => $recordId,
                'source_noun' => 'User Record',
                'delete_success_message' => 'User record deleted successfully.',
                'not_found_message' => 'User record log was not found.',
            );
            $executeDelete = orderDeleteApprovalBuildStandardDeleteCallback($deleteConfig);
            $deleteApprovalResult = orderDeleteApprovalRequestDelete(
                $connect,
                'user_record_log',
                $recordId,
                $sourceOrderLabel,
                $pageTitle
            );

            if (!empty($deleteApprovalResult['direct_delete'])) {
                $deleteResult = $executeDelete(array(
                    'source_order_id' => $recordId,
                    'source_order_label' => '#' . $recordId,
                ));
                urlJsonResponse(array(
                    'ok' => !empty($deleteResult['success']) ? 1 : 0,
                    'message' => isset($deleteResult['message']) ? (string) $deleteResult['message'] : 'Unable to delete user record log.',
                ));
            }

            urlJsonResponse(array(
                'ok' => !empty($deleteApprovalResult['success']) ? 1 : 0,
                'message' => isset($deleteApprovalResult['message']) ? (string) $deleteApprovalResult['message'] : 'Unable to prepare user record log delete request.',
            ));
        }

        if ($urlAction === 'save_summary') {
            if ((int) $context['customer_id'] <= 0) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Summary requires a customer record.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Summary requires a customer record.'));
            }

            $summary = urlNormalizeSubmittedUserRecordLogContent((string) post('summary'));
            if (urlGetUserRecordLogContentPlainText($summary) === '') {
                $summary = '';
            }

            $customerId = (int) $context['customer_id'];
            $saveResult = urlSaveCustomerSummary($dbConnect, $tblName, $context, $summary);
            $ok = !empty($saveResult['ok']);
            $savedTable = $ok ? urlGetCustomerSummaryTableName() : $tblName;

            if (!$ok) {
                // The summary row could not be created or written (missing CREATE
                // permission on an older database). Keep the edit instead of losing it by
                // writing the newest visible log row, which is how the box worked before.
                $ok = urlSaveCustomerSummaryLegacy($dbConnect, $tblName, $context, $summary, $saveResult);
                $savedTable = $tblName;
            }

            audit_log(array(
                'log_act' => 'Edit',
                'cdate' => $GLOBALS['cdate'],
                'ctime' => $GLOBALS['ctime'],
                'uid' => USER_ID,
                'cby' => USER_ID,
                'query_rec' => (string) $saveResult['sql'],
                'query_table' => $savedTable,
                'oldval' => (string) $saveResult['old'],
                'changes' => $summary,
                'newval' => '',
                'act_msg' => USER_NAME . ' edited Customer Summary [' . $customerColumn . ' : ' . $customerId . ']',
                'page' => $pageTitle,
                'connect' => $connect,
            ));

            if (!$ok) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Failed to save summary.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Failed to save summary.'));
            }

            if ($urlIsFallback) {
                urlFallbackResponse('Summary saved successfully.', true, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 1, 'message' => 'Summary saved successfully.', 'summary' => $summary));
        }

        if ($urlAction !== 'save') {
            if ($urlIsFallback) {
                urlFallbackResponse('Invalid action.', false, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 0, 'message' => 'Invalid action.'));
        }

        $recordId = (int) post('record_id');
        $content = urlNormalizeSubmittedUserRecordLogContent((string) post('content'));
        if (urlGetUserRecordLogContentPlainText($content) === '') {
            if ($urlIsFallback) {
                urlFallbackResponse('Content is required.', false, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 0, 'message' => 'Content is required.'));
        }

        $submittedNextFollowUpDate = trim((string) post('next_follow_up_date'));
        $nextFollowUpDate = '';
        if ($submittedNextFollowUpDate !== '') {
            $nextFollowUpDate = urlNormalizeUserRecordLogDateValue($submittedNextFollowUpDate);
            if ($nextFollowUpDate === '') {
                if ($urlIsFallback) {
                    urlFallbackResponse('Next Follow-Up Date is invalid.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Next Follow-Up Date is invalid.'));
            }
        }
        $summary = urlNormalizeSubmittedUserRecordLogContent((string) post('summary'));
        if (urlGetUserRecordLogContentPlainText($summary) === '') {
            $summary = '';
        }
        // Editing the box and then submitting the entry (instead of Save Summary) would
        // otherwise leave the box on its previous value. Only write when the text really
        // changed and is not empty, so a broken editor cannot wipe a saved summary.
        if ($summary !== '' && (int) $context['customer_id'] > 0 && function_exists('urlGetCustomerSummary')) {
            $storedSummary = urlGetCustomerSummary($dbConnect, $tblName, $context);
            if ($summary !== $storedSummary) {
                urlSaveCustomerSummary($dbConnect, $tblName, $context, $summary);
            }
        }
        $messageShortcutId = (int) post('message_shortcut_id');
        // Which follow-up case this entry belongs to; 0 means "let the module decide"
        // (reuse the customer's only open case, or open a new customer-sourced one).
        $submittedFollowUpId = (int) post('follow_up_id');
        $followUpTimes = urlNormalizeUserRecordLogShortText(post('follow_up_times'));
        $followUpDay = urlNormalizeUserRecordLogShortText(post('follow_up_day'));
        $hasSummaryColumn = urlUserRecordLogColumnExists($dbConnect, $tblName, 'summary');
        $hasMessageShortcutIdColumn = urlUserRecordLogColumnExists($dbConnect, $tblName, 'message_shortcut_id');
        $hasNextFollowUpDateColumn = urlUserRecordLogColumnExists($dbConnect, $tblName, 'next_follow_up_date');
        $hasFollowUpTimesColumn = urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_times');
        $hasFollowUpDayColumn = urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_day');
        $hasAttachmentSequenceColumn = urlUserRecordLogColumnExists($dbConnect, $tblName, 'attachment_sequence');
        $followUpColumnsReady = $hasNextFollowUpDateColumn && $hasFollowUpTimesColumn && $hasFollowUpDayColumn;
        $hasFollowUpFieldInput = ($nextFollowUpDate !== '' || $followUpTimes !== '' || $followUpDay !== '');
        if ($hasFollowUpFieldInput && !$followUpColumnsReady) {
            if ($urlIsFallback) {
                urlFallbackResponse('User record log follow-up fields are not ready yet. Please run insert_table.php first.', false, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 0, 'message' => 'User record log follow-up fields are not ready yet. Please run insert_table.php first.'));
        }
        if ($summary !== '' && !$hasSummaryColumn) {
            if ($urlIsFallback) {
                urlFallbackResponse('User record log summary field is not ready yet. Please run insert_table.php first.', false, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 0, 'message' => 'User record log summary field is not ready yet. Please run insert_table.php first.'));
        }
        if ($messageShortcutId > 0 && !$hasMessageShortcutIdColumn) {
            if ($urlIsFallback) {
                urlFallbackResponse('User record log message shortcut field is not ready yet. Please run insert_table.php first.', false, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 0, 'message' => 'User record log message shortcut field is not ready yet. Please run insert_table.php first.'));
        }
        if ($messageShortcutId > 0 && empty(urlGetUserRecordLogMessageShortcutById($dbConnect, $messageShortcutId))) {
            if ($urlIsFallback) {
                urlFallbackResponse('Selected message shortcut is invalid.', false, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 0, 'message' => 'Selected message shortcut is invalid.'));
        }

        $submittedAttachments = array();
        if (filter_has_var(INPUT_POST, 'existing_attachments')) {
            $submittedAttachments = urlDecodeUserRecordLogAttachmentList('', (string) post('existing_attachments'));
        } else if (filter_has_var(INPUT_POST, 'existing_attachment')) {
            $submittedAttachments = urlNormalizeUserRecordLogAttachmentList(post('existing_attachment'));
        }

        $uploadedAttachments = array();
        $allowed = array('png', 'jpg', 'jpeg', 'webp', 'pdf');
        $maxFileSize = 10 * 1024 * 1024;
        $mimeByExt = array(
            'png' => array('image/png'),
            'jpg' => array('image/jpeg'),
            'jpeg' => array('image/jpeg'),
            'webp' => array('image/webp'),
            'pdf' => array('application/pdf'),
        );

        $fileEntries = array();
        if (isset($_FILES['attachment'])) {
            $fileField = $_FILES['attachment'];
            $fileNames = isset($fileField['name']) ? $fileField['name'] : array();
            if (is_array($fileNames)) {
                $totalFiles = count($fileNames);
                for ($fileIdx = 0; $fileIdx < $totalFiles; $fileIdx++) {
                    $fileEntries[] = array(
                        'name' => isset($fileField['name'][$fileIdx]) ? $fileField['name'][$fileIdx] : '',
                        'tmp_name' => isset($fileField['tmp_name'][$fileIdx]) ? $fileField['tmp_name'][$fileIdx] : '',
                        'size' => isset($fileField['size'][$fileIdx]) ? (int) $fileField['size'][$fileIdx] : 0,
                        'error' => isset($fileField['error'][$fileIdx]) ? (int) $fileField['error'][$fileIdx] : UPLOAD_ERR_NO_FILE,
                    );
                }
            } else {
                $fileEntries[] = array(
                    'name' => isset($fileField['name']) ? $fileField['name'] : '',
                    'tmp_name' => isset($fileField['tmp_name']) ? $fileField['tmp_name'] : '',
                    'size' => isset($fileField['size']) ? (int) $fileField['size'] : 0,
                    'error' => isset($fileField['error']) ? (int) $fileField['error'] : UPLOAD_ERR_NO_FILE,
                );
            }
        }

        foreach ($fileEntries as $fileEntry) {
            $uploadError = isset($fileEntry['error']) ? (int) $fileEntry['error'] : UPLOAD_ERR_NO_FILE;
            if ($uploadError === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($uploadError !== UPLOAD_ERR_OK) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Failed to upload attachment.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Failed to upload attachment.'));
            }

            $origName = isset($fileEntry['name']) ? (string) $fileEntry['name'] : '';
            $tmpPath = isset($fileEntry['tmp_name']) ? (string) $fileEntry['tmp_name'] : '';
            $fileSize = isset($fileEntry['size']) ? (int) $fileEntry['size'] : 0;
            $ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));

            if (!in_array($ext, $allowed, true)) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Attachment must be png, jpg, jpeg, webp or pdf.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Attachment must be png, jpg, jpeg, webp or pdf.'));
            }
            if ($fileSize <= 0 || $fileSize > $maxFileSize) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Attachment size is invalid or exceeds 10MB.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Attachment size is invalid or exceeds 10MB.'));
            }

            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $detectedMime = $finfo ? finfo_file($finfo, $tmpPath) : '';
                if ($finfo) {
                    finfo_close($finfo);
                }

                $allowedMime = isset($mimeByExt[$ext]) ? $mimeByExt[$ext] : array();
                if ($detectedMime === false) {
                    $detectedMime = '';
                }
                if (!empty($allowedMime) && !in_array((string) $detectedMime, $allowedMime, true)) {
                    if ($urlIsFallback) {
                        urlFallbackResponse('Attachment MIME type is not allowed.', false, $context['return_url']);
                    }
                    urlJsonResponse(array('ok' => 0, 'message' => 'Attachment MIME type is not allowed.'));
                }
            }

            $newName = 'record_' . date('Ymd_His') . '_' . USER_ID . '_' . mt_rand(1000, 9999) . '.' . $ext;
            if (!move_uploaded_file($tmpPath, $uploadDir . $newName)) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Failed to upload attachment.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Failed to upload attachment.'));
            }

            $uploadedAttachments[] = $newName;
        }

        if ($recordId > 0) {
            $currentRst = getData('*', "id='" . $recordId . "' AND status='A'", 'LIMIT 1', $tblName, $dbConnect);
            if (!$currentRst || $currentRst->num_rows === 0) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Record not found.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Record not found.'));
            }

            $currentRow = $currentRst->fetch_assoc();
            $currentCustomerId = isset($currentRow[$customerColumn]) ? (int) $currentRow[$customerColumn] : 0;
            if (!empty($context['customer_only']) && (int) $context['customer_id'] !== $currentCustomerId) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Record not found.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Record not found.'));
            }
            if (!urlWithin3Days(isset($currentRow['created_at']) ? $currentRow['created_at'] : '')) {
                if ($urlIsFallback) {
                    urlFallbackResponse('This record can no longer be edited (more than 3 days).', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'This record can no longer be edited (more than 3 days).'));
            }

            if (filter_has_var(INPUT_POST, 'existing_attachments')) {
                $attachmentNames = $submittedAttachments;
            } else {
                $attachmentNames = urlDecodeUserRecordLogAttachmentList(isset($currentRow['attachment']) ? $currentRow['attachment'] : '');
            }
            if (!empty($uploadedAttachments)) {
                $attachmentNames = urlNormalizeUserRecordLogAttachmentList(array_merge($attachmentNames, $uploadedAttachments));
            } else {
                $attachmentNames = urlNormalizeUserRecordLogAttachmentList($attachmentNames);
            }

            $attachmentValue = urlEncodeUserRecordLogAttachmentColumnValue($attachmentNames);
            $attachmentSequenceValue = urlEncodeUserRecordLogAttachmentList($attachmentNames);
            $updateParts = array(
                "content='" . urlEsc($dbConnect, $content) . "'",
                "attachment='" . urlEsc($dbConnect, $attachmentValue) . "'",
            );
            if ($hasAttachmentSequenceColumn) {
                $updateParts[] = "attachment_sequence='" . urlEsc($dbConnect, $attachmentSequenceValue) . "'";
            }
            if ($hasSummaryColumn) {
                $updateParts[] = "summary=" . ($summary !== '' ? ("'" . urlEsc($dbConnect, $summary) . "'") : 'NULL');
            }
            if ($hasMessageShortcutIdColumn) {
                $updateParts[] = "message_shortcut_id=" . ($messageShortcutId > 0 ? $messageShortcutId : 'NULL');
            }
            if ($hasNextFollowUpDateColumn) {
                $updateParts[] = "next_follow_up_date=" . ($nextFollowUpDate !== '' ? ("'" . urlEsc($dbConnect, $nextFollowUpDate) . "'") : 'NULL');
            }
            if ($hasFollowUpTimesColumn) {
                $updateParts[] = "follow_up_times=" . ($followUpTimes !== '' ? ("'" . urlEsc($dbConnect, $followUpTimes) . "'") : 'NULL');
            }
            if ($hasFollowUpDayColumn) {
                $updateParts[] = "follow_up_day=" . ($followUpDay !== '' ? ("'" . urlEsc($dbConnect, $followUpDay) . "'") : 'NULL');
            }
            // Push the follow-up date into the customer follow-up module so this entry and
            // the Follow Up List describe the same follow-up, then remember which case and
            // round it landed on.
            // Capture what this entry is rescheduling before the new date is stored, so the
            // entry can say which follow-up it replaced instead of only showing its own.
            $previousFollowUpSnapshotJson = urlBuildPreviousFollowUpSnapshotJson(
                $dbConnect,
                $tblName,
                $context,
                $nextFollowUpDate,
                (int) $recordId
            );

            $followUpSync = urlSyncUserRecordLogFollowUp($dbConnect, $context, array(
                'next_follow_up_date' => $nextFollowUpDate,
                'follow_up_round' => $followUpTimes,
                'message_shortcut_id' => $messageShortcutId,
                'follow_up_id' => $submittedFollowUpId > 0
                    ? $submittedFollowUpId
                    : (isset($currentRow['follow_up_id']) ? (int) $currentRow['follow_up_id'] : 0),
            ));
            if (trim((string) $followUpSync['message']) !== '') {
                if ($urlIsFallback) {
                    urlFallbackResponse($followUpSync['message'], false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => $followUpSync['message']));
            }
            if ($followUpSync['follow_up_id'] > 0 && urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_id')) {
                $updateParts[] = "follow_up_id=" . (int) $followUpSync['follow_up_id'];
                if ($followUpSync['round_id'] > 0 && urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_round_id')) {
                    $updateParts[] = "follow_up_round_id=" . (int) $followUpSync['round_id'];
                }
            }
            if ($previousFollowUpSnapshotJson !== '' && urlUserRecordLogColumnExists($dbConnect, $tblName, 'previous_follow_up_info')) {
                $updateParts[] = "previous_follow_up_info='" . urlEsc($dbConnect, $previousFollowUpSnapshotJson) . "'";
            }
            $updateParts[] = "updated_by='" . urlEsc($dbConnect, USER_ID) . "'";
            $updateParts[] = "updated_at=NOW()";

            $sql = "UPDATE " . $tblName . " SET
                " . implode(",
                ", $updateParts) . "
                WHERE id='" . $recordId . "'";
            $ok = mysqli_query($dbConnect, $sql);

            $editFields = array();
            $editOld = array();
            $editNew = array();
            $oldContent = isset($currentRow['content']) ? (string) $currentRow['content'] : '';
            $oldAttachment = isset($currentRow['attachment']) ? (string) $currentRow['attachment'] : '';
            $oldAttachmentSequence = isset($currentRow['attachment_sequence']) ? (string) $currentRow['attachment_sequence'] : '';
            if ($oldContent !== $content) {
                $editFields[] = 'content';
                $editOld[] = $oldContent;
                $editNew[] = $content;
            }
            if ($oldAttachment !== $attachmentValue) {
                $editFields[] = 'attachment';
                $editOld[] = $oldAttachment;
                $editNew[] = $attachmentValue;
            }
            if ($hasAttachmentSequenceColumn && $oldAttachmentSequence !== $attachmentSequenceValue) {
                $editFields[] = 'attachment_sequence';
                $editOld[] = $oldAttachmentSequence;
                $editNew[] = $attachmentSequenceValue;
            }
            if ($hasSummaryColumn) {
                $oldSummary = isset($currentRow['summary']) ? trim((string) $currentRow['summary']) : '';
                if ($oldSummary !== $summary) {
                    $editFields[] = 'summary';
                    $editOld[] = $oldSummary;
                    $editNew[] = $summary;
                }
            }
            if ($hasMessageShortcutIdColumn) {
                $oldMessageShortcutId = isset($currentRow['message_shortcut_id']) ? (int) $currentRow['message_shortcut_id'] : 0;
                if ($oldMessageShortcutId !== $messageShortcutId) {
                    $editFields[] = 'message_shortcut_id';
                    $editOld[] = $oldMessageShortcutId > 0 ? (string) $oldMessageShortcutId : '';
                    $editNew[] = $messageShortcutId > 0 ? (string) $messageShortcutId : '';
                }
            }
            if ($hasNextFollowUpDateColumn) {
                $oldNextFollowUpDate = isset($currentRow['next_follow_up_date']) ? trim((string) $currentRow['next_follow_up_date']) : '';
                if ($oldNextFollowUpDate !== $nextFollowUpDate) {
                    $editFields[] = 'next_follow_up_date';
                    $editOld[] = $oldNextFollowUpDate;
                    $editNew[] = $nextFollowUpDate;
                }
            }
            if ($hasFollowUpTimesColumn) {
                $oldFollowUpTimes = isset($currentRow['follow_up_times']) ? trim((string) $currentRow['follow_up_times']) : '';
                if ($oldFollowUpTimes !== $followUpTimes) {
                    $editFields[] = 'follow_up_times';
                    $editOld[] = $oldFollowUpTimes;
                    $editNew[] = $followUpTimes;
                }
            }
            if ($hasFollowUpDayColumn) {
                $oldFollowUpDay = isset($currentRow['follow_up_day']) ? trim((string) $currentRow['follow_up_day']) : '';
                if ($oldFollowUpDay !== $followUpDay) {
                    $editFields[] = 'follow_up_day';
                    $editOld[] = $oldFollowUpDay;
                    $editNew[] = $followUpDay;
                }
            }

            $customerAuditValue = $currentCustomerId > 0 ? (string) $currentCustomerId : 'Empty Value';
            $baseEditActMsg = function_exists('actMsgLog')
                ? actMsgLog($recordId, $editFields, '', $editOld, $editNew, $tblName, 'Edit', (!empty($ok) ? '' : mysqli_error($dbConnect)))
                : (USER_NAME . ' edited User Record Log [ID=' . $recordId . ']');
            $editActMsg = rtrim($baseEditActMsg) . ' [' . $customerColumn . ' : ' . $customerAuditValue . ']';

            $log = array(
                'log_act' => 'Edit',
                'cdate' => $GLOBALS['cdate'],
                'ctime' => $GLOBALS['ctime'],
                'uid' => USER_ID,
                'cby' => USER_ID,
                'query_rec' => $sql,
                'query_table' => $tblName,
                'oldval' => implodeWithComma($editOld),
                'changes' => implodeWithComma($editNew),
                'newval' => '',
                'act_msg' => $editActMsg,
                'page' => $pageTitle,
                'connect' => $connect,
            );
            audit_log($log);

            if (!$ok) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Failed to update record.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Failed to update record.'));
            }

            if ($urlIsFallback) {
                urlFallbackResponse(urlAppendFollowUpWarning('Record updated successfully.', $followUpSync), true, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 1, 'message' => urlAppendFollowUpWarning('Record updated successfully.', $followUpSync)));
        }

        $customerIdSql = 'NULL';
        if ((int) $context['customer_id'] > 0) {
            $customerIdSql = "'" . (int) $context['customer_id'] . "'";
        }

        $attachmentNames = urlNormalizeUserRecordLogAttachmentList($uploadedAttachments);
        $attachmentValue = urlEncodeUserRecordLogAttachmentColumnValue($attachmentNames);
        $attachmentSequenceValue = urlEncodeUserRecordLogAttachmentList($attachmentNames);
        $insertColumns = array(
            $customerColumn,
            'content',
            'attachment',
        );
        $insertValues = array(
            $customerIdSql,
            "'" . urlEsc($dbConnect, $content) . "'",
            "'" . urlEsc($dbConnect, $attachmentValue) . "'",
        );
        if ($hasSummaryColumn) {
            $insertColumns[] = 'summary';
            $insertValues[] = $summary !== '' ? ("'" . urlEsc($dbConnect, $summary) . "'") : 'NULL';
        }
        if ($hasAttachmentSequenceColumn) {
            $insertColumns[] = 'attachment_sequence';
            $insertValues[] = "'" . urlEsc($dbConnect, $attachmentSequenceValue) . "'";
        }
        if ($hasMessageShortcutIdColumn) {
            $insertColumns[] = 'message_shortcut_id';
            $insertValues[] = $messageShortcutId > 0 ? (string) $messageShortcutId : 'NULL';
        }
        if ($hasNextFollowUpDateColumn) {
            $insertColumns[] = 'next_follow_up_date';
            $insertValues[] = $nextFollowUpDate !== '' ? ("'" . urlEsc($dbConnect, $nextFollowUpDate) . "'") : 'NULL';
        }
        if ($hasFollowUpTimesColumn) {
            $insertColumns[] = 'follow_up_times';
            $insertValues[] = $followUpTimes !== '' ? ("'" . urlEsc($dbConnect, $followUpTimes) . "'") : 'NULL';
        }
        if ($hasFollowUpDayColumn) {
            $insertColumns[] = 'follow_up_day';
            $insertValues[] = $followUpDay !== '' ? ("'" . urlEsc($dbConnect, $followUpDay) . "'") : 'NULL';
        }

        // Push the follow-up date into the customer follow-up module so this entry and the
        // Follow Up List describe the same follow-up, then remember which case and round it
        // landed on.
        // Capture what this entry is rescheduling before the new date is stored, so the
        // entry can say which follow-up it replaced instead of only showing its own.
        $previousFollowUpSnapshotJson = urlBuildPreviousFollowUpSnapshotJson(
            $dbConnect,
            $tblName,
            $context,
            $nextFollowUpDate,
            0
        );

        $followUpSync = urlSyncUserRecordLogFollowUp($dbConnect, $context, array(
            'next_follow_up_date' => $nextFollowUpDate,
            'follow_up_round' => $followUpTimes,
            'message_shortcut_id' => $messageShortcutId,
            'follow_up_id' => $submittedFollowUpId,
        ));
        if (trim((string) $followUpSync['message']) !== '') {
            if ($urlIsFallback) {
                urlFallbackResponse($followUpSync['message'], false, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 0, 'message' => $followUpSync['message']));
        }
        if ($followUpSync['follow_up_id'] > 0 && urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_id')) {
            $insertColumns[] = 'follow_up_id';
            $insertValues[] = (int) $followUpSync['follow_up_id'];
            if ($followUpSync['round_id'] > 0 && urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_round_id')) {
                $insertColumns[] = 'follow_up_round_id';
                $insertValues[] = (int) $followUpSync['round_id'];
            }
        }
        if ($previousFollowUpSnapshotJson !== '' && urlUserRecordLogColumnExists($dbConnect, $tblName, 'previous_follow_up_info')) {
            $insertColumns[] = 'previous_follow_up_info';
            $insertValues[] = "'" . urlEsc($dbConnect, $previousFollowUpSnapshotJson) . "'";
        }

        // Re-saving the same message on the same follow-up round is that follow-up moving
        // on, so update the entry it already has instead of adding a near-identical row.
        $reusableLogRow = urlFindReusableFollowUpLogRow(
            $dbConnect,
            $tblName,
            $context,
            (int) $followUpSync['follow_up_id'],
            (int) $followUpSync['round_id'],
            $content
        );
        $reusableLogId = !empty($reusableLogRow) ? (int) $reusableLogRow['id'] : 0;
        if ($reusableLogId > 0) {
            // Record what actually moved, not the whole new state: the point of the
            // history is to show the change at a glance.
            $reuseChanges = urlBuildFollowUpLogChangeList($reusableLogRow, array(
                'next_follow_up_date' => $nextFollowUpDate,
                'follow_up_times' => $followUpTimes,
                'follow_up_day' => $followUpDay,
            ));

            $reuseUpdateParts = array();
            if ($hasNextFollowUpDateColumn) {
                $reuseUpdateParts[] = "next_follow_up_date=" . ($nextFollowUpDate !== '' ? ("'" . urlEsc($dbConnect, $nextFollowUpDate) . "'") : 'NULL');
            }
            if ($hasFollowUpTimesColumn) {
                $reuseUpdateParts[] = "follow_up_times=" . ($followUpTimes !== '' ? ("'" . urlEsc($dbConnect, $followUpTimes) . "'") : 'NULL');
            }
            if ($hasFollowUpDayColumn) {
                $reuseUpdateParts[] = "follow_up_day=" . ($followUpDay !== '' ? ("'" . urlEsc($dbConnect, $followUpDay) . "'") : 'NULL');
            }
            if ($hasMessageShortcutIdColumn) {
                $reuseUpdateParts[] = "message_shortcut_id=" . ($messageShortcutId > 0 ? $messageShortcutId : 'NULL');
            }
            if ($previousFollowUpSnapshotJson !== '' && urlUserRecordLogColumnExists($dbConnect, $tblName, 'previous_follow_up_info')) {
                $reuseUpdateParts[] = "previous_follow_up_info='" . urlEsc($dbConnect, $previousFollowUpSnapshotJson) . "'";
            }
            if (urlUserRecordLogColumnExists($dbConnect, $tblName, 'follow_up_history')) {
                $reuseHistoryJson = urlAppendFollowUpLogHistory($dbConnect, $tblName, $reusableLogId, array(
                    'time' => date('Y-m-d H:i:s'),
                    'action' => 'Updated from customer page',
                    'changes' => $reuseChanges,
                    'by' => (string) USER_NAME,
                ));
                $reuseUpdateParts[] = "follow_up_history='" . urlEsc($dbConnect, $reuseHistoryJson) . "'";
            }
            $reuseUpdateParts[] = "updated_by='" . urlEsc($dbConnect, USER_ID) . "'";
            $reuseUpdateParts[] = "updated_at=NOW()";

            $reuseSql = "UPDATE " . $tblName . " SET
                " . implode(",
                ", $reuseUpdateParts) . "
                WHERE id='" . (int) $reusableLogId . "'";
            $reuseOk = mysqli_query($dbConnect, $reuseSql);

            if (function_exists('audit_log')) {
                audit_log(array(
                    'log_act' => 'Edit',
                    'cdate' => $GLOBALS['cdate'],
                    'ctime' => $GLOBALS['ctime'],
                    'uid' => USER_ID,
                    'cby' => USER_ID,
                    'query_rec' => $reuseSql,
                    'query_table' => $tblName,
                    'oldval' => '',
                    'changes' => 'next_follow_up_date=' . $nextFollowUpDate . ', follow_up_times=' . $followUpTimes,
                    'newval' => '',
                    'act_msg' => USER_NAME . ' updated the follow-up on User Record Log [ID=' . (int) $reusableLogId . '] instead of adding a duplicate entry.',
                    'page' => $pageTitle,
                    'connect' => $connect,
                ));
            }

            if (!$reuseOk) {
                if ($urlIsFallback) {
                    urlFallbackResponse('Failed to update the existing follow-up record.', false, $context['return_url']);
                }
                urlJsonResponse(array('ok' => 0, 'message' => 'Failed to update the existing follow-up record.'));
            }

            if ($urlIsFallback) {
                urlFallbackResponse(urlAppendFollowUpWarning('Existing follow-up record updated.', $followUpSync), true, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 1, 'message' => urlAppendFollowUpWarning('Existing follow-up record updated.', $followUpSync)));
        }

        $insertColumns = array_merge($insertColumns, array('created_by', 'created_at', 'updated_by', 'updated_at', 'status'));
        $insertValues = array_merge($insertValues, array(
            "'" . urlEsc($dbConnect, USER_ID) . "'",
            'NOW()',
            "'" . urlEsc($dbConnect, USER_ID) . "'",
            'NOW()',
            "'A'",
        ));

        $sql = "INSERT INTO " . $tblName . " (
                " . implode(",
                ", $insertColumns) . "
            ) VALUES (
                " . implode(",
                ", $insertValues) . "
            )";
        $ok = mysqli_query($dbConnect, $sql);
        $newId = (int) $dbConnect->insert_id;
        $addFields = array('content', 'attachment');
        $addNew = array($content, $attachmentValue);
        if ($hasAttachmentSequenceColumn) {
            $addFields[] = 'attachment_sequence';
            $addNew[] = $attachmentSequenceValue;
        }
        if ($hasSummaryColumn) {
            $addFields[] = 'summary';
            $addNew[] = $summary;
        }
        if ($hasMessageShortcutIdColumn) {
            $addFields[] = 'message_shortcut_id';
            $addNew[] = $messageShortcutId > 0 ? (string) $messageShortcutId : '';
        }
        if ($hasNextFollowUpDateColumn) {
            $addFields[] = 'next_follow_up_date';
            $addNew[] = $nextFollowUpDate;
        }
        if ($hasFollowUpTimesColumn) {
            $addFields[] = 'follow_up_times';
            $addNew[] = $followUpTimes;
        }
        if ($hasFollowUpDayColumn) {
            $addFields[] = 'follow_up_day';
            $addNew[] = $followUpDay;
        }
        $customerAuditValue = (int) $context['customer_id'] > 0 ? (string) ((int) $context['customer_id']) : 'Empty Value';
        $baseAddActMsg = function_exists('actMsgLog')
            ? actMsgLog($newId, $addFields, $addNew, '', '', $tblName, 'Add', (!empty($ok) ? '' : mysqli_error($dbConnect)))
            : (USER_NAME . ' added User Record Log [ID=' . $newId . ']');
        $addActMsg = rtrim($baseAddActMsg) . ' [' . $customerColumn . ' : ' . $customerAuditValue . ']';

        $log = array(
            'log_act' => 'Add',
            'cdate' => $GLOBALS['cdate'],
            'ctime' => $GLOBALS['ctime'],
            'uid' => USER_ID,
            'cby' => USER_ID,
            'query_rec' => $sql,
            'query_table' => $tblName,
            'oldval' => '',
            'changes' => '',
            'newval' => implodeWithComma($addNew),
            'act_msg' => $addActMsg,
            'page' => $pageTitle,
            'connect' => $connect,
        );
        audit_log($log);

        if (!$ok) {
            if ($urlIsFallback) {
                urlFallbackResponse('Failed to add record.', false, $context['return_url']);
            }
            urlJsonResponse(array('ok' => 0, 'message' => 'Failed to add record.'));
        }

        if ($urlIsFallback) {
            urlFallbackResponse(urlAppendFollowUpWarning('Record added successfully.', $followUpSync), true, $context['return_url']);
        }
        urlJsonResponse(array('ok' => 1, 'message' => urlAppendFollowUpWarning('Record added successfully.', $followUpSync)));
    }
}

if (!function_exists('urlRenderUserRecordLogModule')) {
    function urlRenderUserRecordLogModule($connect, $financeConnect, $options = array())
    {
        $tblName = isset($options['table_name']) ? $options['table_name'] : urlGetUserRecordLogTableName();
        $dbConnect = $connect instanceof mysqli ? $connect : $financeConnect;
        $requestedCustomerColumn = '';
        if (isset($options['customer_column'])) {
            $requestedCustomerColumn = urlSanitizeUserRecordLogCustomerColumn($options['customer_column']);
        } else if (isset($options['context']) && is_array($options['context']) && isset($options['context']['customer_column'])) {
            $requestedCustomerColumn = urlSanitizeUserRecordLogCustomerColumn($options['context']['customer_column']);
        }
        $customerColumn = urlGetUserRecordLogCustomerColumn($dbConnect, $tblName, $requestedCustomerColumn);
        $context = isset($options['context']) && is_array($options['context'])
            ? $options['context']
            : urlResolveUserRecordLogContext($connect, $financeConnect, $options);
        $context['customer_column'] = $customerColumn;
        $sectionHeading = isset($options['section_heading']) ? (string) $options['section_heading'] : '';
        $showScopeNote = !isset($options['show_scope_note']) || (bool) $options['show_scope_note'];
        $approvalPanelHtml = isset($options['approval_panel_html']) ? trim((string) $options['approval_panel_html']) : '';
        $approvalRecordId = isset($options['approval_record_id']) ? (int) $options['approval_record_id'] : 0;
        $moduleActionUrl = isset($options['approval_action_url']) && trim((string) $options['approval_action_url']) !== ''
            ? trim((string) $options['approval_action_url'])
            : rtrim((string) $GLOBALS['SITEURL'], '/') . '/users/user_record_log.php';
        if ($approvalPanelHtml !== '' && $approvalRecordId > 0) {
            $context['approval_record_id'] = $approvalRecordId;
            $context['approval_panel_html'] = $approvalPanelHtml;
            $context['approval_action_url'] = $moduleActionUrl;
        }
        $pathReturn = isset($context['return_url']) ? (string) $context['return_url'] : '';
        $initialList = urlBuildListHtml($connect, $dbConnect, $tblName, $context);
        $currentSummary = urlGetCustomerSummary($dbConnect, $tblName, $context);
        if ($dbConnect instanceof mysqli && defined('MESSAGE_SHORTCUTS') && function_exists('generateDBData')) {
            generateDBData((string) MESSAGE_SHORTCUTS, $dbConnect);
        }
        $messageShortcutOptions = urlGetUserRecordLogMessageShortcutOptions($dbConnect);
        $config = array(
            'ajaxUrl' => isset($context['ajax_url']) ? (string) $context['ajax_url'] : (rtrim((string) $GLOBALS['SITEURL'], '/') . '/users/user_record_log.php'),
            'customerId' => isset($context['customer_id']) ? (int) $context['customer_id'] : 0,
            'customerColumn' => isset($context['customer_column']) ? (string) $context['customer_column'] : '',
            'pathReturn' => $pathReturn,
            'siteUrl' => rtrim((string) $GLOBALS['SITEURL'], '/'),
            'uploadWebDir' => trim((string) urlGetUserRecordLogUploadWebDir(), '/'),
            'currentSummary' => $currentSummary,
            'messageShortcuts' => $messageShortcutOptions,
            'messageShortcutTable' => defined('MESSAGE_SHORTCUTS') ? (string) MESSAGE_SHORTCUTS : '',
            'confirmationPageName' => 'User Record Log',
            'approvalMode' => ($approvalPanelHtml !== '' && $approvalRecordId > 0) ? 1 : 0,
            'approvalRequestId' => isset($options['approval_request_id']) ? (int) $options['approval_request_id'] : 0,
            'approvalRecordId' => $approvalRecordId,
        );
        $configJson = json_encode($config);
        ?>
        <div class="user-record-log-module mt-4">
            <style>
                .user-record-log-module .btn {
                    text-transform: none !important;
                }

                .user-record-log-module .url-log-row.url-row-odd .card-header,
                .user-record-log-module .url-log-row.url-row-odd .card-body {
                    background-color: #ffffff;
                }

                .user-record-log-module .url-log-row.url-row-even .card-header,
                .user-record-log-module .url-log-row.url-row-even .card-body {
                    background-color: #F7F3E1;
                }

                .user-record-log-module .url-log-row.url-system-record .card-header {
                    background-color: #ffe6e6;
                    position: relative;
                }

                .user-record-log-module .user-record-log-approval-panel {
                    margin-top: -1rem;
                }

                .user-record-log-module .user-record-log-approval-panel .alert {
                    margin-bottom: 0 !important;
                    border-radius: 0 0 0.375rem 0.375rem;
                }

                .user-record-log-module .url-system-record-icon {
                    position: absolute;
                    top: 50%;
                    right: 1rem;
                    transform: translateY(-50%);
                }

                .user-record-log-module .url-content-row {
                    width: 100%;
                }

                .user-record-log-module .url-log-content-wrap {
                    flex: 1 1 260px;
                    min-width: 0;
                }

                .user-record-log-module .url-log-content {
                    line-height: 1.65;
                    word-break: break-word;
                }

                .user-record-log-module .url-log-content p:last-child,
                .user-record-log-module .url-log-content ul:last-child,
                .user-record-log-module .url-log-content ol:last-child,
                .user-record-log-module .url-log-content blockquote:last-child,
                .user-record-log-module .url-log-content h1:last-child,
                .user-record-log-module .url-log-content h2:last-child,
                .user-record-log-module .url-log-content h3:last-child,
                .user-record-log-module .url-log-content h4:last-child {
                    margin-bottom: 0;
                }

                .user-record-log-module .url-log-content > p,
                .user-record-log-module .url-log-content > ul,
                .user-record-log-module .url-log-content > ol,
                .user-record-log-module .url-log-content > blockquote,
                .user-record-log-module .url-log-content > h1,
                .user-record-log-module .url-log-content > h2,
                .user-record-log-module .url-log-content > h3,
                .user-record-log-module .url-log-content > h4 {
                    margin-top: 0;
                    margin-bottom: 1rem;
                }

                .user-record-log-module .url-log-content > * + * {
                    margin-top: 0.9rem;
                }

                /* Conversation digest. Stored content is sanitised: every attribute is
                   stripped, so these blocks must be styled by class name rather than by
                   inline styles written at save time. */
                .user-record-log-module .url-log-content .ct-digest-head {
                    background: #173b50;
                    color: #fff;
                    padding: 10px 14px;
                    border-radius: 8px 8px 0 0;
                    font-weight: 600;
                }
                .user-record-log-module .url-log-content .ct-digest-head .meta {
                    font-weight: 400;
                    font-size: 12px;
                    color: #bcd3df;
                    margin-left: 10px;
                }
                .user-record-log-module .url-log-content .ct-digest-box {
                    background: #f7fbfc;
                    border: 1px solid #d8e2e8;
                    border-top: 0;
                    padding: 12px 14px;
                }
                .user-record-log-module .url-log-content .ct-digest-box.warn {
                    background: #fdfbf6;
                }
                .user-record-log-module .url-log-content .ct-digest-box.next {
                    background: #f4f9f4;
                    border-radius: 0 0 8px 8px;
                    padding-bottom: 14px;
                }
                .user-record-log-module .url-log-content .ct-digest-label {
                    font-weight: 600;
                    font-size: 13px;
                    color: #1c5b7d;
                    margin-bottom: 6px;
                }
                .user-record-log-module .url-log-content .ct-digest-box.warn .ct-digest-label { color: #8a6a1c; }
                .user-record-log-module .url-log-content .ct-digest-box.next .ct-digest-label { color: #2b6640; }
                .user-record-log-module .url-log-content .ct-digest-box ul {
                    margin: 0;
                    padding-left: 20px;
                    line-height: 1.8;
                }
                .user-record-log-module .url-log-content .ct-day {
                    border-top: 1px solid #e2eaef;
                    padding-top: 10px;
                    margin-top: 14px;
                }
                .user-record-log-module .url-log-content .ct-day-title {
                    font-weight: 600;
                    color: #173b50;
                    font-size: 15px;
                }
                .user-record-log-module .url-log-content .ct-day-title .meta {
                    font-weight: 400;
                    font-size: 12px;
                    color: #6b7c86;
                    margin-left: 10px;
                }
                .user-record-log-module .url-log-content .ct-said {
                    background: #eef7f1;
                    border-left: 3px solid #2b6640;
                    padding: 9px 12px;
                    margin: 8px 0;
                    border-radius: 0 4px 4px 0;
                    color: #1f5c33;
                }
                .user-record-log-module .url-log-content .ct-reply {
                    background: #eef4f8;
                    border-left: 3px solid #1c5b7d;
                    padding: 9px 12px;
                    margin: 8px 0;
                    border-radius: 0 4px 4px 0;
                    color: #134a66;
                }
                .user-record-log-module .url-log-content .ct-said .who,
                .user-record-log-module .url-log-content .ct-reply .who {
                    font-weight: 600;
                    font-size: 13px;
                    margin-bottom: 2px;
                }
                .user-record-log-module .url-log-content .ct-line {
                    margin: 3px 0;
                    line-height: 1.75;
                }
                .user-record-log-module .url-log-content .ct-time {
                    color: #5b8ca6;
                    margin-right: 6px;
                }
                .user-record-log-module .url-log-content .ct-said .ct-time { color: #4a8560; }

                .user-record-log-module .url-log-content > h1,
                .user-record-log-module .url-log-content > h2,
                .user-record-log-module .url-log-content > h3,
                .user-record-log-module .url-log-content > h4 {
                    line-height: 1.35;
                    margin-top: 1.5rem !important;
                    margin-bottom: 1rem !important;
                }

                .user-record-log-module .url-log-content > h1:first-child,
                .user-record-log-module .url-log-content > h2:first-child,
                .user-record-log-module .url-log-content > h3:first-child,
                .user-record-log-module .url-log-content > h4:first-child {
                    margin-top: 0 !important;
                }

                .user-record-log-module .url-log-content > :last-child {
                    margin-bottom: 0 !important;
                }

                .user-record-log-module .url-log-content > p:has(> br:only-child) {
                    min-height: 1.25rem;
                }

                .user-record-log-module .url-log-content p {
                    margin: 0 !important;
                    padding-top: 0;
                    padding-bottom: 1rem;
                }

                .user-record-log-module .url-log-content p + p {
                    margin-top: 0 !important;
                    padding-top: 0.25rem;
                }

                .user-record-log-module .url-log-content h1,
                .user-record-log-module .url-log-content h2,
                .user-record-log-module .url-log-content h3,
                .user-record-log-module .url-log-content h4 {
                    line-height: 1.35;
                    margin: 0 !important;
                    padding-top: 1.25rem;
                    padding-bottom: 0.75rem;
                }

                .user-record-log-module .url-log-content > h1:first-child,
                .user-record-log-module .url-log-content > h2:first-child,
                .user-record-log-module .url-log-content > h3:first-child,
                .user-record-log-module .url-log-content > h4:first-child {
                    padding-top: 0;
                }

                .user-record-log-module .url-log-content ul,
                .user-record-log-module .url-log-content ol {
                    padding-left: 1.4rem;
                }

                .user-record-log-module .url-log-content blockquote {
                    margin: 0 0 1rem;
                    padding-left: 0.9rem;
                    border-left: 3px solid #d6d9e0;
                    color: #566071;
                }

                .user-record-log-module .url-attachment-action {
                    flex: 0 0 170px;
                    width: 170px;
                    max-width: 100%;
                }

                .user-record-log-module .url-attachment-title {
                    font-weight: 600;
                    font-size: 0.875rem;
                    margin-bottom: 0.5rem;
                }

                .user-record-log-module .url-attachment-preview-grid {
                    display: grid;
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: 8px;
                }

                .user-record-log-module .url-attachment-thumb {
                    position: relative;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    width: 100%;
                    min-height: 78px;
                    border: 1px solid #d7dce5;
                    border-radius: 12px;
                    background: #ffffff;
                    overflow: hidden;
                    cursor: pointer;
                    padding: 0;
                    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
                }

                .user-record-log-module .url-attachment-thumb:hover {
                    transform: translateY(-1px);
                    border-color: #6f93ff;
                    box-shadow: 0 8px 18px rgba(37, 74, 158, 0.12);
                }

                .user-record-log-module .url-attachment-thumb img {
                    width: 100%;
                    height: 100%;
                    max-height: 132px;
                    object-fit: cover;
                    display: block;
                }

                .user-record-log-module .url-attachment-sequence {
                    position: absolute;
                    top: 5px;
                    left: 5px;
                    z-index: 2;
                    min-width: 22px;
                    height: 22px;
                    padding: 0 6px;
                    border-radius: 999px;
                    background: rgba(20, 39, 75, 0.88);
                    color: #fff;
                    font-size: 0.72rem;
                    font-weight: 700;
                    line-height: 22px;
                }

                .user-record-log-module .url-attachment-thumb-file {
                    flex-direction: column;
                    gap: 6px;
                    padding: 10px 8px;
                    text-align: center;
                }

                .user-record-log-module .url-attachment-file-ext {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    min-width: 48px;
                    height: 28px;
                    padding: 0 10px;
                    border-radius: 999px;
                    background: #eef4ff;
                    color: #2756c4;
                    font-size: 0.75rem;
                    font-weight: 700;
                    letter-spacing: 0.04em;
                }

                .user-record-log-module .url-attachment-file-name {
                    display: -webkit-box;
                    -webkit-line-clamp: 2;
                    -webkit-box-orient: vertical;
                    overflow: hidden;
                    font-size: 0.78rem;
                    line-height: 1.35;
                    color: #3f4b5d;
                    word-break: break-word;
                }

                .user-record-log-module .url-editor-note {
                    margin-top: 0.5rem;
                    color: #6d7685;
                    font-size: 0.82rem;
                }

                .user-record-log-module .url-summary-wrap {
                    border: 1px solid #d9e1f2;
                    border-radius: 12px;
                    background: #f8fbff;
                    padding: 16px;
                }

                .user-record-log-module .url-summary-note {
                    color: #5e6c84;
                    font-size: 0.82rem;
                }

                .user-record-log-module #url_summary_editor_wrap .tox.tox-tinymce {
                    min-height: 180px;
                }

                .user-record-log-module .url-log-summary {
                    white-space: normal;
                    word-break: break-word;
                    line-height: 1.6;
                }

                .user-record-log-module .si-attach-wrap {
                    border: 1px solid #e2e2e2;
                    border-radius: 8px;
                    padding: 12px;
                }

                .user-record-log-module .url-attachment-form-footer {
                    display: flex;
                    justify-content: center;
                    align-items: center;
                    gap: 10px;
                    flex-wrap: wrap;
                    margin-top: 14px;
                    padding-top: 14px;
                    border-top: 1px solid #eceff4;
                }

                .user-record-log-module .url-save-log-btn {
                    min-width: 168px;
                    padding: 0.72rem 1.35rem;
                    font-size: 0.98rem;
                    font-weight: 600;
                }

                .user-record-log-module .url-cancel-log-btn {
                    padding: 0.72rem 1.15rem;
                    font-size: 0.95rem;
                }

                .user-record-log-module .si-attach-preview {
                    min-height: 180px;
                    border: 1px dashed #d0d0d0;
                    border-radius: 8px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    background: #fafafa;
                    padding: 10px;
                }

                .user-record-log-module .si-attach-preview img {
                    max-width: 100%;
                    max-height: 260px;
                    object-fit: contain;
                }

                .user-record-log-module .si-attachment-input-row {
                    display: flex;
                    align-items: flex-start;
                    gap: 6px;
                }

                .user-record-log-module .si-attachment-input-row .user-record-log-attachment-input {
                    flex: 1;
                }

                .user-record-log-module .url-existing-attachment-list {
                    display: flex;
                    flex-direction: column;
                    gap: 6px;
                }

                .user-record-log-module .url-existing-attachment-item {
                    display: flex;
                    align-items: center;
                    gap: 8px;
                }

                .user-record-log-module .url-existing-attachment-link {
                    word-break: break-word;
                }

                .user-record-log-module .url-remove-existing-attachment-btn {
                    border: 0;
                    background: transparent;
                    color: #d22b2b;
                    padding: 0;
                    line-height: 1;
                    cursor: pointer;
                }

                .user-record-log-module .url-attachment-sequence-controls {
                    display: flex;
                    gap: 4px;
                    flex: 0 0 auto;
                }

                .user-record-log-module .url-attachment-sequence-btn {
                    min-width: 30px;
                    padding: 0.25rem 0.45rem;
                }

                .user-record-log-module .url-attachment-sequence-label {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    min-width: 24px;
                    font-size: 0.8rem;
                    font-weight: 700;
                    color: #2756c4;
                }

                .user-record-log-module .url-edit-preview-item {
                    position: relative;
                    display: inline-flex;
                }

                .user-record-log-module .url-edit-preview-open-btn {
                    width: 120px;
                    min-height: 120px;
                }

                .user-record-log-module .url-edit-preview-item img {
                    cursor: pointer;
                }

                .user-record-log-module .url-edit-preview-remove-btn {
                    position: absolute;
                    top: -8px;
                    right: -8px;
                    width: 24px;
                    height: 24px;
                    border-radius: 999px;
                    border: 0;
                    background: #d22b2b;
                    color: #ffffff;
                    font-size: 14px;
                    line-height: 24px;
                    text-align: center;
                    cursor: pointer;
                    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.18);
                }

                .user-record-log-module .url-filter-label-nowrap {
                    white-space: nowrap;
                }

                .user-record-log-module .url-log-extra-fields {
                    display: flex;
                    flex-wrap: wrap;
                    gap: 0.5rem;
                    font-size: 0.9rem;
                    color: #4f5a6b;
                }

                .user-record-log-module .url-log-reschedule-note {
                    margin-top: 0.5rem;
                    padding: 0.5rem 0.75rem;
                    border-left: 3px solid #f0ad4e;
                    background-color: #fff8ec;
                    border-radius: 4px;
                    font-size: 0.9rem;
                    color: #4f5a6b;
                }

                .user-record-log-module .url-log-reschedule-previous {
                    margin-top: 0.25rem;
                    font-style: italic;
                }

                .user-record-log-module .url-log-history {
                    margin-top: 0.5rem;
                    padding: 0.5rem 0.75rem;
                    border-left: 3px solid #6c8ebf;
                    background-color: #f4f7fb;
                    border-radius: 4px;
                    font-size: 0.85rem;
                    color: #4f5a6b;
                }

                .user-record-log-module .url-log-history-title {
                    font-weight: 600;
                    margin-bottom: 0.25rem;
                }

                .user-record-log-module .url-log-history-row {
                    padding: 0.25rem 0;
                }

                .user-record-log-module .url-log-history-row + .url-log-history-row {
                    border-top: 1px solid #e3e9f2;
                }

                .user-record-log-module .url-log-history-time {
                    color: #8a94a6;
                }

                .user-record-log-module .url-log-history-by {
                    color: #8a94a6;
                }

                .user-record-log-module .url-log-history-change {
                    display: flex;
                    flex-wrap: wrap;
                    align-items: center;
                    gap: 0.4rem;
                    margin-top: 0.2rem;
                    padding-left: 0.25rem;
                }

                .user-record-log-module .url-log-history-field {
                    color: #6b7688;
                    min-width: 8.5rem;
                }

                .user-record-log-module .url-log-history-from {
                    color: #99a1ae;
                    text-decoration: line-through;
                }

                .user-record-log-module .url-log-history-arrow {
                    color: #99a1ae;
                }

                .user-record-log-module .url-log-history-to {
                    font-weight: 700;
                    color: #1f6f43;
                    background-color: #e4f6ea;
                    border-radius: 4px;
                    padding: 0.05rem 0.4rem;
                }

                .user-record-log-module .url-log-history-detail {
                    color: #6b7688;
                }

                .user-record-log-module .url-log-extra-sep {
                    color: #93a0b4;
                }

                .user-record-log-module .url-attachment-modal {
                    position: fixed;
                    inset: 0;
                    z-index: 1050;
                    background: rgba(0, 0, 0, 0.7);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 20px;
                }

                .user-record-log-module .url-attachment-modal-dialog {
                    position: relative;
                    width: min(1600px, 98vw);
                    height: min(94vh, 1100px);
                    background: #ffffff;
                    border-radius: 8px;
                    padding: 24px;
                    overflow: hidden;
                }

                .user-record-log-module .url-attachment-modal-close {
                    position: absolute;
                    top: 2px;
                    right: 10px;
                    border: 0;
                    background: transparent;
                    font-size: 28px;
                    line-height: 1;
                    color: #333333;
                    cursor: pointer;
                }

                .user-record-log-module .url-attachment-preview-content {
                    width: 100%;
                    height: 100%;
                    display: flex;
                    min-height: 0;
                    flex-direction: column;
                    padding-top: 16px;
                }

                .user-record-log-module .url-attachment-preview-media {
                    display: flex;
                    flex: 1 1 auto;
                    align-items: center;
                    justify-content: center;
                    width: 100%;
                    min-height: 0;
                    overflow: hidden;
                }

                .user-record-log-module .url-attachment-preview-media img {
                    max-width: 100%;
                    max-height: 100%;
                    object-fit: contain;
                }

                .user-record-log-module .url-attachment-preview-media iframe {
                    width: 100%;
                    height: 100%;
                    border: 0;
                }

                .user-record-log-module .url-attachment-modal-navigation {
                    display: flex;
                    flex: 0 0 auto;
                    align-items: center;
                    justify-content: center;
                    gap: 8px;
                    width: 100%;
                    min-height: 48px;
                    margin-top: 12px;
                }

                .user-record-log-module .tox.tox-tinymce {
                    position: relative;
                    border: 2px solid #006ce7 !important;
                    border-radius: 10px;
                    box-shadow: none !important;
                    box-sizing: border-box;
                    overflow: hidden;
                    resize: vertical;
                    min-height: 280px;
                    max-height: none;
                }

                .user-record-log-module .url-editor-resize-handle {
                    position: absolute;
                    right: 5px;
                    bottom: 5px;
                    z-index: 10;
                    width: 30px;
                    height: 26px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    border: 2px solid #006ce7;
                    border-radius: 6px;
                    background: #e4efff;
                    color: #006ce7;
                    box-shadow: 0 1px 4px rgba(9, 30, 66, 0.24);
                    font-size: 20px;
                    font-weight: 700;
                    line-height: 1;
                    pointer-events: none;
                }

                .user-record-log-module .tox.tox-tinymce.tox-edit-focus {
                    border: 2px solid #006ce7 !important;
                    box-shadow: none !important;
                }

                .user-record-log-module .tox.tox-tinymce.tox-edit-focus .tox-edit-area::before {
                    opacity: 0 !important;
                }

                body.url-modal-open {
                    overflow: hidden;
                }

                @media (max-width: 767.98px) {
                    .user-record-log-module .url-attachment-modal {
                        padding: 6px;
                    }

                    .user-record-log-module .url-attachment-modal-dialog {
                        width: calc(100vw - 12px);
                        height: calc(100vh - 12px);
                        height: calc(100dvh - 12px);
                        max-width: none;
                        max-height: none;
                        padding: 32px 8px 8px;
                        border-radius: 10px;
                    }

                    .user-record-log-module .url-attachment-preview-content {
                        padding-top: 4px;
                    }

                    .user-record-log-module .url-attachment-preview-media img {
                        width: 100%;
                        height: 100%;
                        object-fit: contain;
                    }

                    .user-record-log-module .url-attachment-modal-navigation {
                        min-height: 44px;
                        margin-top: 8px;
                    }

                    .user-record-log-module .url-attachment-action {
                        flex: 1 1 100%;
                        width: 100%;
                    }

                    .user-record-log-module .url-attachment-preview-grid {
                        grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
                    }

                    .user-record-log-module .url-attachment-form-footer {
                        justify-content: center;
                    }

                    .user-record-log-module .url-save-log-btn,
                    .user-record-log-module .url-cancel-log-btn {
                        width: 100%;
                    }
                }
            </style>
            <div class="card mb-3">
                <div class="card-body">
                    <div class="url-summary-wrap">
                        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2">
                            <label class="form-label fw-bold mb-0" for="url_summary">Summary</label>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-rounded btn-outline-primary d-none" id="url_summary_edit_btn">Edit Summary</button>
                                <button type="button" class="btn btn-sm btn-rounded btn-outline-primary" id="url_summary_submit_btn">Save Summary</button>
                            </div>
                        </div>
                        <div id="url_summary_editor_wrap">
                            <textarea class="form-control" id="url_summary" rows="4" placeholder="Enter summary"><?php echo htmlspecialchars($currentSummary, ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                        <div id="url_summary_view_wrap" class="d-none">
                            <div id="url_summary_view" class="url-log-summary"><?php echo $currentSummary !== '' ? urlRenderUserRecordLogContentHtml($currentSummary) : ''; ?></div>
                            <div id="url_summary_empty" class="url-summary-note<?php echo $currentSummary === '' ? '' : ' d-none'; ?>">No summary available.</div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($sectionHeading !== '') { ?>
                <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
                    <h5 class="mb-0"><?php echo htmlspecialchars($sectionHeading, ENT_QUOTES, 'UTF-8'); ?></h5>
                    <?php if ($showScopeNote && !empty($context['customer_label'])) { ?>
                        <span class="text-muted small">Customer: <?php echo htmlspecialchars((string) $context['customer_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php } ?>
                </div>
            <?php } ?>

            <div id="url_alert" class="alert d-none"></div>

            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="mb-3">Add / Edit User Log</h5>
                    <form id="url_form" method="post" action="<?php echo htmlspecialchars($moduleActionUrl, ENT_QUOTES, 'UTF-8'); ?>" enctype="multipart/form-data" autocomplete="off">
                        <input type="hidden" name="url_action" value="save">
                        <input type="hidden" name="record_id" id="url_record_id" value="0">
                        <input type="hidden" name="existing_attachment" id="url_existing_attachment" value="">
                        <input type="hidden" name="existing_attachments" id="url_existing_attachments" value="[]">
                        <input type="hidden" name="message_shortcut_id" id="url_message_shortcut_id" value="">
                        <input type="hidden" name="customer_id" value="<?php echo isset($context['customer_id']) ? (int) $context['customer_id'] : 0; ?>">
                        <input type="hidden" name="customer_column" value="<?php echo htmlspecialchars(isset($context['customer_column']) ? (string) $context['customer_column'] : '', ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="return_url" value="<?php echo htmlspecialchars($pathReturn, ENT_QUOTES, 'UTF-8'); ?>">

                        <div class="mb-3">
                            <label class="form-label" for="url_message_shortcut_label">Message Shortcut</label>
                            <div class="autocomplete">
                                <input type="text" class="form-control" id="url_message_shortcut_label" placeholder="Type to search message shortcut" autocomplete="off">
                            </div>
                            <div class="url-editor-note">Selecting a shortcut will replace the current content with the shortcut message.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="url_content">Content</label>
                            <textarea class="form-control" id="url_content" name="content" rows="4" required></textarea>
                            <div class="url-editor-note">Supports paragraphs, bold text, emoji, and bullet or numbered lists.</div>
                        </div>
                        <?php
                        $followUpCaseOptions = urlGetUserRecordLogFollowUpCaseOptions($connect, $context);
                        $followUpModuleAvailable = urlGetUserRecordLogPlatformFromCustomerColumn(isset($context['customer_column']) ? $context['customer_column'] : '') !== ''
                            && (int) (isset($context['customer_id']) ? $context['customer_id'] : 0) > 0;
                        $followUpCurrentRoundNo = urlGetUserRecordLogCurrentFollowUpRound($connect, $context);
                        ?>
                        <?php if ($followUpModuleAvailable) { ?>
                            <div class="mb-3">
                                <label class="form-label" for="url_follow_up_id">Follow-Up Case</label>
                                <select class="form-select" id="url_follow_up_id" name="follow_up_id">
                                    <option value="0">Auto (use the open case, or start a new one)</option>
                                    <?php foreach ($followUpCaseOptions as $followUpCaseOption) { ?>
                                        <option value="<?php echo (int) $followUpCaseOption['id']; ?>"><?php echo htmlspecialchars($followUpCaseOption['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                                    <?php } ?>
                                </select>
                                <div class="url-editor-note">Setting a Next Follow-Up Date below schedules it on this follow-up case, so it also shows in the Follow Up List.</div>
                            </div>
                        <?php } ?>
                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label" for="url_next_follow_up_date">Next Follow-Up Date</label>
                                <input type="date" class="form-control" id="url_next_follow_up_date" name="next_follow_up_date">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label" for="url_follow_up_times">Follow-Up Round</label>
                                <input type="number" min="1" step="1" class="form-control" id="url_follow_up_times" name="follow_up_times"
                                       value="<?php echo $followUpCurrentRoundNo > 0 ? (int) $followUpCurrentRoundNo : ''; ?>"
                                       data-current-round="<?php echo (int) $followUpCurrentRoundNo; ?>">
                                <div class="url-editor-note">This is the follow-up round on the customer's case. Lowering it moves the follow-up backwards and notifies the admins.</div>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label" for="url_follow_up_day">Follow-Up Day</label>
                                <input type="text" class="form-control" id="url_follow_up_day" name="follow_up_day">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="url_attachment">Attachment</label>
                            <div class="si-attach-wrap">
                                <div class="row g-3 align-items-start">
                                    <div class="col-12 col-md-6">
                                            <div id="url_attachment_inputs">
                                                <div class="mb-2 si-attachment-input-row">
                                                    <input class="form-control user-record-log-attachment-input" type="file" name="attachment[]" id="url_attachment" accept=".png,.jpg,.jpeg,.webp,.pdf,application/pdf">
                                                    <div class="url-attachment-sequence-controls">
                                                        <button class="btn btn-sm btn-outline-secondary url-move-upload-attachment-btn" type="button" data-direction="up" title="Move attachment earlier" aria-label="Move attachment earlier">&#8593;</button>
                                                        <button class="btn btn-sm btn-outline-secondary url-move-upload-attachment-btn" type="button" data-direction="down" title="Move attachment later" aria-label="Move attachment later">&#8595;</button>
                                                        <button class="mt-1 add-user-record-log-attachment-btn" id="action_menu_btn" type="button" title="Add another attachment"><i class="fa-regular fa-square-plus fa-xl" style="color:#37c22e"></i></button>
                                                    </div>
                                                </div>
                                            </div>
                                        <small class="text-muted">Click + to add more attachments. Use the arrows to arrange the upload sequence. Supports image and PDF files.</small>
                                        <div class="mt-2" id="url_existing_attachment_links"></div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <div class="si-attach-preview">
                                            <div id="url_attachment_img_list" style="display:flex;flex-wrap:wrap;gap:8px;justify-content:center;"></div>
                                            <span id="url_attachment_placeholder" class="text-muted">Image / PDF preview</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="url-attachment-form-footer">
                                    <button type="button" class="btn btn-sm btn-rounded btn-secondary url-cancel-log-btn" id="url_cancel_edit_btn" style="display:none;">Cancel Edit</button>
                                    <button type="submit" class="btn btn-rounded btn-primary url-save-log-btn" id="url_submit_btn">Save User Log</button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="mb-3">Search &amp; Filter</h5>
                    <div class="row g-3 url-filter-row">
                        <div class="col-md-3">
                            <label class="form-label" for="url_keyword">Keyword (content)</label>
                            <input class="form-control" type="text" id="url_keyword" placeholder="Type keyword...">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="url_filter_date">Date</label>
                            <input class="form-control" type="date" id="url_filter_date">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="url_filter_user">User</label>
                            <select class="form-select" id="url_filter_user">
                                <option value="">All Users</option>
                                <?php
                                $safeUserTable = defined('USR_USER') ? USR_USER : 'user';
                                $uSql = 'SELECT id,name,username FROM ' . $safeUserTable . " WHERE status='A' ORDER BY name ASC";
                                $uRst = mysqli_query($connect, $uSql);
                                if ($uRst && $uRst->num_rows > 0) {
                                    while ($u = $uRst->fetch_assoc()) {
                                        $uLabel = !empty($u['name']) ? $u['name'] : $u['username'];
                                        echo '<option value="' . htmlspecialchars((string) $u['id'], ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars((string) $uLabel, ENT_QUOTES, 'UTF-8') . '</option>';
                                    }
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label url-filter-label-nowrap" for="url_filter_attachment">Has Attachment</label>
                            <select class="form-select" id="url_filter_attachment">
                                <option value="">All</option>
                                <option value="Y">Yes</option>
                                <option value="N">No</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="row g-2">
                                <div class="col-6 col-md-auto d-grid">
                                    <button type="button" class="btn btn-sm btn-rounded btn-info text-white w-100" id="url_apply_filter_btn">Apply</button>
                                </div>
                                <div class="col-6 col-md-auto d-grid">
                                    <button type="button" class="btn btn-sm btn-rounded btn-secondary w-100" id="url_reset_filter_btn">Reset</button>
                                </div>
                                <div class="col-12 col-md-auto d-grid">
                                    <button type="button" class="btn btn-sm btn-rounded btn-outline-primary w-100" id="url_expand_all_btn">Expand All</button>
                                </div>
                                <div class="col-12 col-md-auto d-grid">
                                    <button type="button" class="btn btn-sm btn-rounded btn-outline-primary w-100" id="url_collapse_all_btn">Collapse All</button>
                                </div>
                                <div class="col-12 col-md-auto d-grid">
                                    <button type="button" class="btn btn-sm btn-rounded btn-outline-primary w-100" id="url_expand_system_btn">Expand System</button>
                                </div>
                                <div class="col-12 col-md-auto d-grid">
                                    <button type="button" class="btn btn-sm btn-rounded btn-outline-primary w-100" id="url_collapse_system_btn">Collapse System</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center flex-wrap mb-2">
                <div class="dataTables_length" id="url_dataTables_length">
                    <label class="mb-0">Show
                        <select id="url_page_size" aria-controls="url_list_container" class="form-select form-select-sm d-inline-block w-auto mx-2">
                            <option value="10">10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                            <option value="-1">All</option>
                        </select>
                        entries
                    </label>
                </div>
            </div>

            <div id="url_loading" class="alert alert-info d-none">Loading...</div>
            <div id="url_list_container"><?php echo isset($initialList['html']) ? $initialList['html'] : ''; ?></div>
            <div class="d-flex justify-content-between align-items-center flex-wrap mt-3">
                <div id="url_paging_summary" class="dataTables_info" role="status" aria-live="polite"></div>
                <div id="url_pagination" class="dataTables_paginate paging_simple_numbers"></div>
            </div>

            <div id="url_attachment_preview_modal" class="url-attachment-modal d-none" role="dialog" aria-modal="true" aria-label="Attachment preview">
                <div class="url-attachment-modal-dialog">
                    <button type="button" class="url-attachment-modal-close" id="url_attachment_modal_close" aria-label="Close">&times;</button>
                    <div id="url_attachment_preview_content" class="url-attachment-preview-content"></div>
                </div>
            </div>
        </div>

        <script>
            window.__USER_RECORD_LOG_CONFIG = <?php echo $configJson ? $configJson : '{}'; ?>;
        </script>
        <script src="<?php echo htmlspecialchars(rtrim((string) $GLOBALS['SITEURL'], '/') . '/header/tinymce/tinymce.min.js?v=' . @filemtime(ROOT . '/header/tinymce/tinymce.min.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
        <script src="<?php echo htmlspecialchars(rtrim((string) $GLOBALS['SITEURL'], '/') . '/js/user_record_log.js?v=' . @filemtime(ROOT . '/js/user_record_log.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
        <?php
    }
}
