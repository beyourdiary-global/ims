<?php
ob_start();

$currentPagePin = 85;
$pageTitle = "Shopee Customer Record";

include_once '../menuHeader.php';
include_once '../checkCurrentPagePin.php';
include_once ROOT . '/include/customer_tag.php';
$pageTitle = getPinGroupNameById($connect, $currentPagePin);
include_once ROOT . '/include/user_record_log.php';
include_once ROOT . '/include/customer_timeline_preview.php';

$tblName = SHOPEE_CUST_INFO;

if (!function_exists('scrEsc')) {
    function scrEsc($conn, $val)
    {
        return mysqli_real_escape_string($conn, (string) $val);
    }
}

if (!function_exists('shopeeCustomerRecordRedirectToTable')) {
    function shopeeCustomerRecordRedirectToTable($redirectPage)
    {
        header('Location: ' . $redirectPage);
        exit;
    }
}

//Current Page Action And Data ID
$dataId = !empty(input('id')) ? input('id') : post('id');
$act = !empty(input('act')) ? input('act') : post('act');
$actionBtnValue = ($act === 'I') ? 'addRecord' : 'updRecord';

$redirectPage = $SITEURL . '/shopee/shopee_cust_info_table.php';
$redirectLink = ("<script>location.href = '$redirectPage';</script>");
$clearLocalStorage = '<script>clearLocalStoragePreservingCustomerRecordFilters();</script>';

//Check a current page pin is exist or not
$pageAction = getPageAction($act);
$pageActionTitle = $pageAction . " " . $pageTitle;
$pinAccess = checkCurrentPin($connect, $pageTitle);

if (!function_exists('resolveLookupValue')) {
    function resolveLookupValue($tblName, $rawValue, $displayField, $connect, $altDisplayField = '')
    {
        $rawValue = trim((string) $rawValue);
        $resolved = [
            'id' => '',
            'display' => '',
        ];

        if ($rawValue === '' || $rawValue === '0') {
            return $resolved;
        }

        // Escape the raw value before using it in SQL conditions to prevent SQL injection
        $escapedValue = mysqli_real_escape_string($connect, (string) $rawValue);

        $result = getData("id,$displayField", "id = '$escapedValue'", 'LIMIT 1', $tblName, $connect);

        if ((!$result || $result->num_rows === 0) && $altDisplayField !== '') {
            $result = getData("id,$displayField", "$altDisplayField = '$escapedValue'", 'LIMIT 1', $tblName, $connect);
        }

        if ((!$result || $result->num_rows === 0) && $displayField !== $altDisplayField) {
            $result = getData("id,$displayField", "$displayField = '$escapedValue'", 'LIMIT 1', $tblName, $connect);
        }

        if ($result && $result->num_rows > 0) {
            $lookupRow = $result->fetch_assoc();
            $resolved['id'] = $lookupRow['id'];
            $resolved['display'] = $lookupRow[$displayField];
        } else {
            // Keep original value for non-empty non-zero legacy text values.
            $resolved['id'] = $rawValue;
            $resolved['display'] = $rawValue;
        }

        return $resolved;
    }
}

// to display data to input
if ($dataId) { //edit/remove/view
    $result = getData('*', "id = '$dataId'", 'LIMIT 1', $tblName, $finance_connect);

    if ($result != false && $result->num_rows > 0) {
        $dataExisted = 1;
        $row = $result->fetch_assoc();
    } else {
        // If $result is false or no data found ($act==null)
        $errorExist = 1;
        $_SESSION['tempValConfirmBox'] = true;
        $act = "F";
    }
}

if (isset($row['id']) && isActionAllowed($pageAction, $pinAccess)) {
    customerTimelineHandleFollowUpReviewPost(
        $connect,
        'shopee',
        (int) $row['id'],
        $SITEURL . '/shopee/shopee_cust_info.php?id=' . (int) $row['id'] . (trim((string) $act) !== '' ? '&act=' . urlencode((string) $act) : '')
    );
}

// Adding, editing, deleting an entry and rewriting the Summary all live in the timeline
// now, so it needs the same right the old log module needed to show its form.
$canManageCustomerRecords = isActionAllowed($pageAction, $pinAccess) && $act !== 'I';
if (isset($row['id']) && $act !== 'I') {
    customerTimelineHandleEntryPost(
        $connect,
        'shopee',
        (int) $row['id'],
        $SITEURL . '/shopee/shopee_cust_info.php?id=' . (int) $row['id'],
        $canManageCustomerRecords
    );
}

$shopeeCustomerPageUrl = $SITEURL . '/shopee/shopee_cust_info.php?id=' . (int) $dataId;
$shopeeUserRecordLogApproval = orderDeleteApprovalPrepareUserRecordLogCustomerPage(
    $connect,
    (int) $dataId,
    $pageTitle,
    $shopeeCustomerPageUrl
);

$shopeeCustomerLabelMeta = array();
$shopeeCustomerLabelDisplayHtml = '';
if (isset($dataExisted) && !empty($dataId) && $act !== 'I' && isset($row['id']) && (int) $row['id'] > 0) {
    $shopeeCustomerLabelMap = customerLabelGetCustomerLabelMap($connect, 'shopee', array((int) $row['id']));
    $shopeeCustomerLabelMeta = isset($shopeeCustomerLabelMap[(int) $row['id']]) ? $shopeeCustomerLabelMap[(int) $row['id']] : array();
    $shopeeCustomerLabelDisplayHtml = customerLabelRenderPageHeader($shopeeCustomerLabelMeta);
}

if (!($dataId) && !($act)) {
    renderNotificationScript('Invalid action.', 'error', $redirectPage);

}

if ($dataId && numberInput('open_order_id') !== '') {
    $openOrderId = (int) numberInput('open_order_id');
    if ($openOrderId > 0) {
        $orderRst = getData('id,orderID', "id='$openOrderId'", 'LIMIT 1', SHOPEE_SG_ORDER_REQ, $finance_connect);
        if ($orderRst && $orderRst->num_rows > 0) {
            $orderRow = $orderRst->fetch_assoc();
            $orderNo = isset($orderRow['orderID']) ? $orderRow['orderID'] : ('#' . $openOrderId);
            $log = [
                'log_act' => 'View',
                'cdate' => $cdate,
                'ctime' => $ctime,
                'uid' => USER_ID,
                'cby' => USER_ID,
                'query_rec' => "order_id=" . $openOrderId,
                'query_table' => SHOPEE_SG_ORDER_REQ,
                'act_msg' => USER_NAME . " opened Shopee order detail [<b>" . $orderNo . "</b>] from <b><i>" . $pageTitle . "</i></b>.",
                'page' => $pageTitle,
                'connect' => $connect,
            ];
            audit_log($log);
        }
        echo "<script>location.href='" . $SITEURL . "/shopee/shopee_order_req.php?id=" . $openOrderId . "';</script>";
        exit;
    }
}

$shopeeCustomerTagPlatform = 'shopee';
$shopeeCustomerTagCustomerId = (isset($row['id']) ? (int) $row['id'] : 0);
$shopeeCustomerTagDisplayName = isset($row['buyer_username']) ? trim((string) $row['buyer_username']) : '';
$shopeeCustomerTagDraftToken = customerTagResolveDraftToken($act);
$shopeeCustomerFreshAddPage = ($act === 'I' && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'GET' && !customerTagIsAjaxRequest());
customerTagResetDraftOnFreshAddPage($shopeeCustomerTagPlatform, $act, $shopeeCustomerTagDraftToken);
$shopeeCustomerTagState = array();
if ($shopeeCustomerFreshAddPage) {
    customerTagClearDraftTags($shopeeCustomerTagPlatform, $shopeeCustomerTagDraftToken);
}
$shopeeCustomerTagState = customerTagHandlePost($connect, $shopeeCustomerTagPlatform, $shopeeCustomerTagCustomerId, $pageTitle, $shopeeCustomerTagDisplayName, $shopeeCustomerTagDraftToken);
$shopeeCustomerActiveTags = $shopeeCustomerFreshAddPage ? array() : customerTagGetDisplayTags($connect, $shopeeCustomerTagPlatform, $shopeeCustomerTagCustomerId, $shopeeCustomerTagDraftToken);
$shopeeCustomerDraftTagIds = customerTagExtractTagIds($shopeeCustomerActiveTags);
$shopeeMemberPointStickyUrl = '';
$shopeeMemberPointStickyCount = 0;
$shopeeMemberPointAccess = checkPinByGroupId($connect, 162);
if (isActionAllowed('View', $shopeeMemberPointAccess) && isset($dataExisted) && !empty($dataId) && $act !== 'I' && isset($row['id']) && (int) $row['id'] > 0) {
    $shopeeMemberPointSnapshot = memberPointBuildCustomerSnapshot($connect, $finance_connect, 'shopee', (int) $row['id'], $row);
    $shopeeMemberPointStickyCount = isset($shopeeMemberPointSnapshot['summary']['active_points']) ? (int) $shopeeMemberPointSnapshot['summary']['active_points'] : 0;
    $shopeeMemberPointStickyUrl = $SITEURL . '/customer/member_point.php?platform=shopee&customer_id=' . (int) $row['id'];
}

//Delete Data
if ($act == 'D') {
    deleteRecord($tblName, '', $dataId, (isset($row['buyer_username']) ? $row['buyer_username'] : ''), $finance_connect, $connect, $cdate, $ctime, $pageTitle);
    if (mysqli_affected_rows($finance_connect) > 0) {
        shopeeCustomerRecordClearListCache();
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            renderNotificationScript('Customer record deleted successfully.', 'success');
            exit;
        }
    }
    $_SESSION['delChk'] = 1;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('actionBtn');
    if ($action === '' || $action === null) {
        $action = post('actionBtnHidden');
    }
    if (($action === '' || $action === null) && ($act === 'I' || $act === 'E')) {
        $action = ($act === 'I') ? 'addRecord' : 'updRecord';
    }

    if ($action === '' || $action === null) {
        $action = '';
    }

    if ($action !== '') {

    switch ($action) {
        case 'addRecord':
        case 'updRecord':
            $scr_username = postSpaceFilter("scr_username");
            $scr_pic = postSpaceFilter("scr_pic_hidden");
            $scr_country = postSpaceFilter("scr_country_hidden");
            $scr_brand = postSpaceFilter("scr_brand_hidden");
            $scr_series = postSpaceFilter("scr_series_hidden");
            $scr_contact = postSpaceFilter("scr_contact");
            $scr_remark = postSpaceFilter("scr_remark");
            $scr_pic_text = postSpaceFilter("scr_pic");
            $scr_country_text = postSpaceFilter("scr_country");
            $scr_brand_text = postSpaceFilter("scr_brand");
            $scr_series_text = postSpaceFilter("scr_series");
            $scr_birthday_day = postSpaceFilter("scr_birthday_day");
            $scr_birthday_month = postSpaceFilter("scr_birthday_month");
            $scr_birthday_year = postSpaceFilter("scr_birthday_year");

            // Normalize hidden lookup IDs. If hidden value is empty/0, resolve by typed text.
            if ($scr_pic === '' || $scr_pic === '0') {
                $resolvedPic = resolveLookupValue(USR_USER, $scr_pic_text, 'name', $connect);
                $scr_pic = (string) $resolvedPic['id'];
            }
            if ($scr_country === '' || $scr_country === '0') {
                $resolvedCountry = resolveLookupValue(COUNTRIES, $scr_country_text, 'nicename', $connect, 'name');
                $scr_country = (string) $resolvedCountry['id'];
            }
            if ($scr_brand === '' || $scr_brand === '0') {
                $resolvedBrand = resolveLookupValue(BRAND, $scr_brand_text, 'name', $connect);
                $scr_brand = (string) $resolvedBrand['id'];
            }
            if ($scr_series === '' || $scr_series === '0') {
                $resolvedSeries = resolveLookupValue(BRD_SERIES, $scr_series_text, 'name', $connect);
                $scr_series = (string) $resolvedSeries['id'];
            }

            $scrBirthdayYear = trim((string) $scr_birthday_year);
            $scrBirthdayMonth = trim((string) $scr_birthday_month);
            $scrBirthdayDay = trim((string) $scr_birthday_day);
            // Partial entries (e.g. only the month) are allowed on purpose; a fully
            // entered date must still be a real calendar date.
            $scrBirthdayValid = true;
            if ($scrBirthdayYear !== '' && ((int) $scrBirthdayYear < 1900 || (int) $scrBirthdayYear > (int) date('Y'))) {
                $scrBirthdayValid = false;
            }
            if ($scrBirthdayMonth !== '' && ((int) $scrBirthdayMonth < 1 || (int) $scrBirthdayMonth > 12)) {
                $scrBirthdayValid = false;
            }
            if ($scrBirthdayDay !== '' && ((int) $scrBirthdayDay < 1 || (int) $scrBirthdayDay > 31)) {
                $scrBirthdayValid = false;
            }
            if ($scrBirthdayValid && $scrBirthdayYear !== '' && $scrBirthdayMonth !== '' && $scrBirthdayDay !== ''
                && !checkdate((int) $scrBirthdayMonth, (int) $scrBirthdayDay, (int) $scrBirthdayYear)) {
                $scrBirthdayValid = false;
            }
            // The birthday columns may not exist yet (migration pending). Detect them so a
            // deploy without the DB migration never breaks adding/editing Shopee customers.
            $scrBirthdayColumnReady = false;
            $scrBirthdayColRst = mysqli_query($finance_connect, "SHOW COLUMNS FROM `" . $tblName . "` LIKE 'birthday_year'");
            if ($scrBirthdayColRst && $scrBirthdayColRst->num_rows > 0) {
                $scrBirthdayColumnReady = true;
            }
            $scrBirthdayInsertCols = $scrBirthdayColumnReady ? ", birthday_year, birthday_month, birthday_day" : '';
            $scrBirthdayInsertVals = $scrBirthdayColumnReady ? (", " . ($scrBirthdayYear !== '' ? (int) $scrBirthdayYear : 'NULL') . ", " . ($scrBirthdayMonth !== '' ? (int) $scrBirthdayMonth : 'NULL') . ", " . ($scrBirthdayDay !== '' ? (int) $scrBirthdayDay : 'NULL')) : '';
            $scrBirthdaySet = $scrBirthdayColumnReady ? (", birthday_year = " . ($scrBirthdayYear !== '' ? (int) $scrBirthdayYear : 'NULL') . ", birthday_month = " . ($scrBirthdayMonth !== '' ? (int) $scrBirthdayMonth : 'NULL') . ", birthday_day = " . ($scrBirthdayDay !== '' ? (int) $scrBirthdayDay : 'NULL')) : '';
            $datafield = $oldvalarr = $chgvalarr = $newvalarr = array();

            if (!$scr_username) {
                $username_err = "Shopee Buyer Username cannot be empty";
                break;
            } else if (!$scr_pic) {
                $pic_err = "Sales Person In Charge cannot be empty";
                break;
            } else if (!$scr_country) {
                $country_err = "Country cannot be empty";
                break;
            } else if (!$scr_brand) {
                $brand_err = "Brand cannot be empty";
                break;
            } else if (!$scr_series) {
                $series_err = "Series cannot be empty";
                break;
            } else if (!$scr_contact) {
                $contact_err = "Whatsapp / Contact Number cannot be empty";
                break;
            } else if (!$scrBirthdayValid) {
                $birthday_err = "Birthday selection is invalid.";
                break;
            } else if ($action == 'addRecord') {
                try {

                    // check value

                    if ($scr_username) {
                        array_push($newvalarr, $scr_username);
                        array_push($datafield, 'buyer_username');
                    }

                    if ($scr_pic) {
                        array_push($newvalarr, $scr_pic);
                        array_push($datafield, 'pic');
                    }

                    if ($scr_country) {
                        array_push($newvalarr, $scr_country);
                        array_push($datafield, 'country');
                    }

                    if ($scr_brand) {
                        array_push($newvalarr, $scr_brand);
                        array_push($datafield, 'brand');
                    }

                    if ($scr_series) {
                        array_push($newvalarr, $scr_series);
                        array_push($datafield, 'series');
                    }

                    if ($scr_contact) {
                        array_push($newvalarr, $scr_contact);
                        array_push($datafield, 'contact_no');
                    }

                    if ($scr_remark) {
                        array_push($newvalarr, $scr_remark);
                        array_push($datafield, 'remark');
                    }

                    if ($scrBirthdayYear !== '' || $scrBirthdayMonth !== '' || $scrBirthdayDay !== '') {
                        array_push($newvalarr, trim($scrBirthdayYear . '-' . $scrBirthdayMonth . '-' . $scrBirthdayDay, '-'));
                        array_push($datafield, 'birthday');
                    }


                    $query = "INSERT INTO " . $tblName . "(buyer_username,pic,country,brand,series,contact_no,remark" . $scrBirthdayInsertCols . ",create_by,create_date,create_time) VALUES ('" . scrEsc($finance_connect, $scr_username) . "','" . scrEsc($finance_connect, $scr_pic) . "','" . scrEsc($finance_connect, $scr_country) . "','" . scrEsc($finance_connect, $scr_brand) . "','" . scrEsc($finance_connect, $scr_series) . "','" . scrEsc($finance_connect, $scr_contact) . "','" . scrEsc($finance_connect, $scr_remark) . "'" . $scrBirthdayInsertVals . ",'" . USER_ID . "',curdate(),curtime())";

                    // Execute the query
                    $returnData = mysqli_query($finance_connect, $query);
                    if ($returnData) {
                        $dataId = $finance_connect->insert_id;
                        customerTagApplyDraftTagsToCustomer($connect, $shopeeCustomerTagPlatform, $dataId, $pageTitle, $scr_username, customerTagGetPostedDraftTagIds(), $shopeeCustomerTagDraftToken);
                        shopeeCustomerRecordClearListCache();
                        $_SESSION['tempValConfirmBox'] = true;
                    } else {
                        $errorMsg = mysqli_error($finance_connect);
                        $err1 = "Failed to add record: " . $errorMsg;
                        $act = "F";
                    }
                } catch (Exception $e) {
                    $errorMsg = $e->getMessage();
                    $err1 = "Failed to add record: " . $errorMsg;
                    $act = "F";
                }
            } else {
                try {
                    // take old value
                    $result = getData('*', "id = '$dataId'", 'LIMIT 1', $tblName, $finance_connect);
                    $row = $result->fetch_assoc();

                    // check value

                    if ($row['buyer_username'] != $scr_username) {
                        array_push($oldvalarr, $row['buyer_username']);
                        array_push($chgvalarr, $scr_username);
                        array_push($datafield, 'buyer_username');
                    }

                    if ($row['pic'] != $scr_pic) {
                        array_push($oldvalarr, $row['pic']);
                        array_push($chgvalarr, $scr_pic);
                        array_push($datafield, 'pic');
                    }

                    if ($row['country'] != $scr_country) {
                        array_push($oldvalarr, $row['country']);
                        array_push($chgvalarr, $scr_country);
                        array_push($datafield, 'country');
                    }

                    if ($row['brand'] != $scr_brand) {
                        array_push($oldvalarr, $row['brand']);
                        array_push($chgvalarr, $scr_brand);
                        array_push($datafield, 'brand');
                    }

                    if ($row['series'] != $scr_series) {
                        array_push($oldvalarr, $row['series']);
                        array_push($chgvalarr, $scr_series);
                        array_push($datafield, 'series');
                    }

                    if ((isset($row['contact_no']) ? $row['contact_no'] : '') != $scr_contact) {
                        array_push($oldvalarr, isset($row['contact_no']) ? $row['contact_no'] : '');
                        array_push($chgvalarr, $scr_contact);
                        array_push($datafield, 'contact_no');
                    }

                    if ($row['remark'] != $scr_remark) {
                        array_push($oldvalarr, $row['remark']);
                        array_push($chgvalarr, $scr_remark);
                        array_push($datafield, 'remark');
                    }

                    // Compare a compact y-m-d summary; missing segments read as ''
                    // so adding/clearing one segment diffs correctly.
                    $scrBirthdayOldSummary = trim(
                        (isset($row['birthday_year']) && $row['birthday_year'] !== null && (string) $row['birthday_year'] !== '' ? (string) (int) $row['birthday_year'] : '')
                        . '-' .
                        (isset($row['birthday_month']) && $row['birthday_month'] !== null && (string) $row['birthday_month'] !== '' ? (string) (int) $row['birthday_month'] : '')
                        . '-' .
                        (isset($row['birthday_day']) && $row['birthday_day'] !== null && (string) $row['birthday_day'] !== '' ? (string) (int) $row['birthday_day'] : ''),
                        '-'
                    );
                    $scrBirthdayNewSummary = trim($scrBirthdayYear . '-' . $scrBirthdayMonth . '-' . $scrBirthdayDay, '-');
                    if ($scrBirthdayColumnReady && $scrBirthdayOldSummary != $scrBirthdayNewSummary) {
                        array_push($oldvalarr, $scrBirthdayOldSummary == '' ? 'Empty Value' : $scrBirthdayOldSummary);
                        array_push($chgvalarr, $scrBirthdayNewSummary == '' ? 'Empty Value' : $scrBirthdayNewSummary);
                        array_push($datafield, 'birthday');
                    }

                    // convert into string
                    $oldval = implode(",", $oldvalarr);
                    $chgval = implode(",", $chgvalarr);

                    if (count($oldvalarr) > 0 && count($chgvalarr) > 0) {
                        $query = "UPDATE " . $tblName . " SET buyer_username = '" . scrEsc($finance_connect, $scr_username) . "', pic = '" . scrEsc($finance_connect, $scr_pic) . "', country = '" . scrEsc($finance_connect, $scr_country) . "', brand = '" . scrEsc($finance_connect, $scr_brand) . "', series = '" . scrEsc($finance_connect, $scr_series) . "', contact_no = '" . scrEsc($finance_connect, $scr_contact) . "', remark = '" . scrEsc($finance_connect, $scr_remark) . "'" . $scrBirthdaySet . ", update_date = curdate(), update_time = curtime(), update_by ='" . USER_ID . "' WHERE id = '" . (int) $dataId . "'";
                        $returnData = mysqli_query($finance_connect, $query);
                        if (!$returnData) {
                            $errorMsg = mysqli_error($finance_connect);
                            $err1 = "Failed to edit record: " . $errorMsg;
                            $act = "F";
                        } else {
                            shopeeCustomerRecordClearListCache();
                            $_SESSION['tempValConfirmBox'] = true;
                        }

                    } else {
                        $act = 'NC';
                    }
                } catch (Exception $e) {
                    $errorMsg = $e->getMessage();
                    $err1 = "Failed to edit record: " . $errorMsg;
                    $act = "F";
                }
            }


            // audit log
            if (isset($query)) {

                $log = [
                    'log_act' => $pageAction,
                    'cdate' => $cdate,
                    'ctime' => $ctime,
                    'uid' => USER_ID,
                    'cby' => USER_ID,
                    'query_rec' => $query,
                    'query_table' => $tblName,
                    'page' => $pageTitle,
                    'connect' => $connect,
                ];

                if ($pageAction == 'Add') {
                    $log['newval'] = implodeWithComma($newvalarr);
                    $log['act_msg'] = actMsgLog($dataId, $datafield, $newvalarr, '', '', $tblName, $pageAction, (!empty($returnData) ? '' : (isset($errorMsg) ? $errorMsg : '')));
                } else if ($pageAction == 'Edit') {
                    $log['oldval'] = implodeWithComma($oldvalarr);
                    $log['changes'] = implodeWithComma($chgvalarr);
                    $log['act_msg'] = actMsgLog($dataId, $datafield, '', $oldvalarr, $chgvalarr, $tblName, $pageAction, (!empty($returnData) ? '' : (isset($errorMsg) ? $errorMsg : '')));
                }
                audit_log($log);
            }

            break;
        case 'back':
            shopeeCustomerRecordRedirectToTable($redirectPage);
            break;
    }
    }
}


if (post('act') == 'D') {
    try {
        // take name
        $result = getData('*', "id = '$id'", 'LIMIT 1', $tblName, $finance_connect);
        $row = $result->fetch_assoc();

        $dataId = $row['id'];

    } catch (Exception $e) {
        echo 'Message: ' . $e->getMessage();
    }
}

//view
if (($dataId) && !($act) && (USER_ID != '') && empty($_SESSION['viewChk']) && empty($_SESSION['delChk'])) {
    $acc_name = isset($dataExisted) ? $row['buyer_username'] : '';
    $_SESSION['viewChk'] = 1;

    if (isset($errorExist)) {
        $viewActMsg = USER_NAME . " fail to viewed the data [<b> ID = " . $dataId . "</b> ] from <b><i>$tblName Table</i></b>.";
    } else {
        $viewActMsg = USER_NAME . " viewed the data [<b> ID = " . $dataId . "</b> ] <b>" . $acc_name . "</b> from <b><i>$tblName Table</i></b>.";
    }

    $log = [
        'log_act' => $pageAction,
        'cdate' => $cdate,
        'ctime' => $ctime,
        'uid' => USER_ID,
        'cby' => USER_ID,
        'act_msg' => $viewActMsg,
        'page' => $pageTitle,
        'connect' => $connect,
    ];

    audit_log($log);
}
?>

<!DOCTYPE html>
<html>

<head>
    <link rel="stylesheet" href="../css/main.css">

</head>

<body>
    

    <div class="page-load-cover" style="display:block !important;">
        <div class="d-flex flex-column my-3 ms-3">
            <p><a href="<?= $redirectPage ?>">
                    <?= $pageTitle ?>
                </a> <i class="fa-solid fa-chevron-right fa-xs"></i>
                <?php
                echo displayPageAction($act, $pageTitle);
                ?>
            </p>

        </div>

        <div id="SCRformContainer" class="container d-flex justify-content-center">
            <div class="col-11 col-md-10 formWidthAdjust">
                <form id="SCRForm" method="post" action="" enctype="multipart/form-data">
                    <input type="hidden" name="customerTagDraftIds" class="customer-tag-draft-input" data-platform="<?= htmlspecialchars($shopeeCustomerTagPlatform, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars(implode(',', $shopeeCustomerDraftTagIds), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="customerTagDraftToken" value="<?= htmlspecialchars($shopeeCustomerTagDraftToken, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="form-group mb-5">
                        <?php $shopeeCustomerPageActionTitle = displayPageAction($act, $pageTitle); ?>
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                            <h2 class="mb-0 customer-tag-page-title" data-base-title="<?= htmlspecialchars($shopeeCustomerPageActionTitle, ENT_QUOTES, 'UTF-8') ?>">
                                <?php
                                echo customerTagRenderTitle($shopeeCustomerPageActionTitle, $shopeeCustomerActiveTags);
                                ?>
                            </h2>
                            <?php if ($dataId && isset($row['id'])) { ?>
                                <nav class="d-flex flex-wrap gap-2 mt-2" aria-label="Customer activity navigation">
                                    <a class="btn btn-sm btn-outline-primary" href="#customer-follow-up-workflow">Follow-Up Records &amp; Approval</a>
                                    <a class="btn btn-sm btn-outline-secondary" href="#customer-activity-timeline">Activity Timeline</a>
                                </nav>
                            <?php } ?>
                            <?php echo customerTagRenderStickyActions($shopeeCustomerTagPlatform, $shopeeCustomerTagCustomerId, isActionAllowed('Edit', $pinAccess) && $act !== 'I', array('member_point_url' => $shopeeMemberPointStickyUrl, 'member_point_count' => $shopeeMemberPointStickyCount)); ?>
                        </div>
                        <?php echo $shopeeCustomerLabelDisplayHtml; ?>
                    </div>

                    <div id="err_msg" class="mb-3">
                        <span class="mt-n2" style="font-size: 21px;">
                            <?php if (isset($err1))
                                echo $err1; ?>
                        </span>
                    </div>

                    <div class="form-group">
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label form_lbl" id="scr_username_lbl" for="scr_username">Shopee Buyer
                                    Username<span class="requireRed">*</span></label>
                                <div class="customer-field-with-label">
                                    <input class="form-control" type="text" name="scr_username" id="scr_username" value="<?php
                                    if (isset($dataExisted) && isset($row['buyer_username']) && !isset($scr_username)) {
                                        echo $row['buyer_username'];
                                    } else if (isset($dataExisted) && isset($row['buyer_username']) && isset($scr_username)) {
                                        echo $scr_username;
                                    } else {
                                        echo '';
                                    } ?>" <?php if ($act == '')
                                         echo 'disabled' ?>>
                                    <?php echo customerLabelRenderInlineSegmentationBadge($shopeeCustomerLabelMeta); ?>
                                </div>

                                <?php if (isset($username_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $username_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>

                            <div class="form-group autocomplete col-md-4 mb-3">
                                <label class="form-label form_lbl" id="scr_pic_lbl" for="scr_pic">Sales Person In
                                    Charge<span class="requireRed">*</span></label>
                                    <?php
                                if(($act == 'I')){
                                $loggedInUserId = USER_ID; // Assuming USER_ID contains the ID of the logged-in user
                                $defaultUser = '';

                                // Retrieve details of the logged-in user
                                $user_rst = getData('name', "id = '$loggedInUserId'", '', USR_USER, $connect);
                                if ($user_rst && $user_rst->num_rows > 0) {
                                    $user_row = $user_rst->fetch_assoc();
                                    $defaultUser = $user_row['name'];
                                }
                                ?>
                                <input class="form-control" type="text" name="scr_pic" id="scr_pic" <?php if ($act == '') echo 'disabled' ?> value="<?php echo $defaultUser ?>">
                                <input type="hidden" name="scr_pic_hidden" id="scr_pic_hidden" value="<?php echo $loggedInUserId ?>">
                                <?php } ?>
                                <?php
                                 if(($act == 'E' || $act == '')){
                                $picData = ['id' => '', 'display' => ''];
                                if (isset($row['pic']) && $row['pic'] !== '') {
                                    $picData = resolveLookupValue(USR_USER, $row['pic'], 'name', $connect);
                                }
                                ?>

                                <input class="form-control" type="text" name="scr_pic" id="scr_pic" <?php if ($act == '')
                                    echo 'disabled' ?> value="<?php echo $picData['display']; ?>">

                                <input type="hidden" name="scr_pic_hidden" id="scr_pic_hidden"
                                    value="<?php echo $picData['id']; ?>">
                                <?php } ?>
                                <?php if (isset($pic_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $pic_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="form-group autocomplete col-md-4 mb-3">
                                <label class="form-label form_lbl" id="scr_country_lbl" for="scr_country">Country<span
                                        class="requireRed">*</span></label>
                                <?php
                                $countryData = ['id' => '', 'display' => ''];
                                if (isset($row['country']) && $row['country'] !== '') {
                                    $countryData = resolveLookupValue(COUNTRIES, $row['country'], 'nicename', $connect, 'name');
                                }
                                ?>

                                <input class="form-control" type="text" name="scr_country" id="scr_country" <?php if ($act == '')
                                    echo 'disabled' ?>
                                        value="<?php echo $countryData['display']; ?>">

                                <input type="hidden" name="scr_country_hidden" id="scr_country_hidden"
                                    value="<?php echo $countryData['id']; ?>">

                                <?php if (isset($country_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $country_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>

                        </div>
                        <div class="row">
                            <div class="form-group autocomplete col-md-4 mb-3">
                                <label class="form-label form_lbl" id="scr_brand_lbl" for="scr_brand">Brand<span
                                        class="requireRed">*</span></label>
                                <?php
                                $brandData = ['id' => '', 'display' => ''];
                                if (isset($row['brand']) && $row['brand'] !== '') {
                                    $brandData = resolveLookupValue(BRAND, $row['brand'], 'name', $connect);
                                }
                                ?>

                                <input class="form-control" type="text" name="scr_brand" id="scr_brand" <?php if ($act == '')
                                    echo 'disabled' ?>
                                        value="<?php echo $brandData['display']; ?>">

                                <input type="hidden" name="scr_brand_hidden" id="scr_brand_hidden"
                                    value="<?php echo $brandData['id']; ?>">

                                <?php if (isset($brand_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $brand_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="form-group autocomplete col-md-4 mb-3">
                                <label class="form-label form_lbl" id="scr_series_lbl" for="scr_series">Series<span
                                        class="requireRed">*</span></label>
                                <?php
                                $seriesData = ['id' => '', 'display' => ''];
                                if (isset($row['series']) && $row['series'] !== '') {
                                    $seriesData = resolveLookupValue(BRD_SERIES, $row['series'], 'name', $connect);
                                }
                                ?>

                                <input class="form-control" type="text" name="scr_series" id="scr_series" <?php if ($act == '')
                                    echo 'disabled' ?>
                                        value="<?php echo $seriesData['display']; ?>">

                                <input type="hidden" name="scr_series_hidden" id="scr_series_hidden"
                                    value="<?php echo $seriesData['id']; ?>">

                                <?php if (isset($series_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $series_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="form-group col-md-4 mb-3">
                                <label class="form-label form_lbl" id="scr_contact_lbl" for="scr_contact">Whatsapp / Contact Number<span class="requireRed">*</span></label>
                                <input class="form-control" type="text" name="scr_contact" id="scr_contact" value="<?php
                                if (isset($dataExisted) && isset($row['contact_no']) && !isset($scr_contact)) {
                                    echo htmlspecialchars((string) $row['contact_no'], ENT_QUOTES, 'UTF-8');
                                } else if (isset($scr_contact)) {
                                    echo htmlspecialchars((string) $scr_contact, ENT_QUOTES, 'UTF-8');
                                } else {
                                    echo '';
                                } ?>" <?php if ($act == '')
                                     echo 'disabled' ?>>
                                <?php if (isset($contact_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1"><?php echo $contact_err; ?></span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="form-group col-md-4 mb-3">
                                <label class="form-label form_lbl" id="scr_birthday_lbl" for="scr_birthday_day">Birthday</label>
                                <?php
                                $scrBdYearValue = isset($row['birthday_year']) && $row['birthday_year'] !== null ? trim((string) $row['birthday_year']) : '';
                                $scrBdMonthValue = isset($row['birthday_month']) && $row['birthday_month'] !== null ? trim((string) $row['birthday_month']) : '';
                                $scrBdDayValue = isset($row['birthday_day']) && $row['birthday_day'] !== null ? trim((string) $row['birthday_day']) : '';
                                if (isset($scr_birthday_year)) { $scrBdYearValue = $scr_birthday_year; }
                                if (isset($scr_birthday_month)) { $scrBdMonthValue = $scr_birthday_month; }
                                if (isset($scr_birthday_day)) { $scrBdDayValue = $scr_birthday_day; }
                                if ($scrBdYearValue === '' && $scrBdMonthValue === '' && $scrBdDayValue === '' && isset($row['birthday']) && !empty($row['birthday']) && substr((string) $row['birthday'], 0, 4) !== '0000') {
                                    $bdParts = explode('-', (string) $row['birthday']);
                                    if (count($bdParts) === 3) {
                                        $scrBdYearValue = (string) (int) $bdParts[0];
                                        $scrBdMonthValue = (string) (int) $bdParts[1];
                                        $scrBdDayValue = (string) (int) $bdParts[2];
                                    }
                                }
                                ?>
                                <div class="d-flex gap-2">
                                    <select class="form-select" name="scr_birthday_day" id="scr_birthday_day" <?php if ($act == '')
                                        echo 'disabled' ?>>
                                        <option value="">Day</option>
                                        <?php for ($bdI = 1; $bdI <= 31; $bdI++) { ?>
                                            <option value="<?= $bdI ?>" <?= ((string) $bdI === $scrBdDayValue) ? 'selected' : '' ?>><?= $bdI ?></option>
                                        <?php } ?>
                                    </select>
                                    <select class="form-select" name="scr_birthday_month" id="scr_birthday_month" <?php if ($act == '')
                                        echo 'disabled' ?>>
                                        <option value="">Month</option>
                                        <?php for ($bdI = 1; $bdI <= 12; $bdI++) { ?>
                                            <option value="<?= $bdI ?>" <?= ((string) $bdI === $scrBdMonthValue) ? 'selected' : '' ?>><?= $bdI ?></option>
                                        <?php } ?>
                                    </select>
                                    <select class="form-select" name="scr_birthday_year" id="scr_birthday_year" <?php if ($act == '')
                                        echo 'disabled' ?>>
                                        <option value="">Year</option>
                                        <?php for ($bdI = (int) date('Y'); $bdI >= 1900; $bdI--) { ?>
                                            <option value="<?= $bdI ?>" <?= ((string) $bdI === $scrBdYearValue) ? 'selected' : '' ?>><?= $bdI ?></option>
                                        <?php } ?>
                                    </select>
                                </div>
                                <?php if (isset($birthday_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1"><?php echo $birthday_err; ?></span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="form-group mb-3">
                                <label class="form-label form_lbl" id="scr_remark_lbl" for="scr_remark">Remark</label>
                                <textarea class="form-control" name="scr_remark" id="scr_remark" rows="3" <?php if ($act == '')
                                    echo 'disabled' ?>><?php if (isset($dataExisted) && isset($row['remark']))
                                    echo $row['remark'] ?></textarea>
                                <?php echo commonRenderCreateUpdateInfo(isset($row) ? $row : array(), $connect, isset($act) ? $act : ''); ?>
                                </div>

                            </div>
                        </div>

                            <div class="form-group mt-3 mb-4 d-flex justify-content-center flex-md-row flex-column">
                                <?php
                                switch ($act) {
                                    case 'I':
                                        echo '<button class="btn btn-lg btn-rounded btn-primary mx-2 mb-2 submitBtn" type="submit" form="SCRForm" name="actionBtn" id="actionBtn" value="addRecord">Add Record</button>';
                                        break;
                                    case 'E':
                                        echo '<button class="btn btn-lg btn-rounded btn-primary mx-2 mb-2 submitBtn" type="submit" form="SCRForm" name="actionBtn" id="actionBtn" value="updRecord">Edit Record</button>';
                                        break;
                                }
                                ?>
                                <button class="btn btn-lg btn-rounded btn-primary mx-2 mb-2 cancel backBtn" type="button" form="SCRForm" name="actionBtn"
                                    id="backBtn" value="back"
                                    onclick="clearLocalStoragePreservingCustomerRecordFilters(); window.location.href = <?= htmlspecialchars(json_encode($redirectPage), ENT_QUOTES, 'UTF-8') ?>;">Back</button>
                            </div>

                    <?php
                    if ($dataId) {
                        $orderRows = array();
                        $sumFinalAmount = 0.00;
                        $buyerId = (int) $dataId;
                        $orderWhere = "status='A' AND buyer='" . $buyerId . "'";

                        $orderSql = "SELECT * FROM " . SHOPEE_SG_ORDER_REQ . " WHERE " . $orderWhere . " ORDER BY date DESC, time DESC, id DESC";
                        $orderRst = mysqli_query($finance_connect, $orderSql);
                        if ($orderRst && $orderRst->num_rows > 0) {
                            while ($orderRow = $orderRst->fetch_assoc()) {
                                $orderRows[] = $orderRow;
                                $sumFinalAmount += (float) (isset($orderRow['final_amt']) ? $orderRow['final_amt'] : 0);
                            }
                        } else if (!$orderRst) {
                            error_log("Shopee order list query failed: " . mysqli_error($finance_connect) . " SQL: " . $orderSql);
                        }
                    ?>
                    <div class="form-group mt-3">
                        <h5 class="mb-3">Order Records</h5>
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered mb-0" id="scr_order_tbl">
                                <thead>
                                    <tr>
                                        <th width="60">S/N</th>
                                        <th width="200">Action</th>
                                        <th>Order ID</th>
                                        <th>Purchase Date</th>
                                        <th>Received Date</th>
                                        <th>Package</th>
                                        <th>Buyer Payment Method</th>
                                        <th>Charges & Fees</th>
                                        <th>Final Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($orderRows)) {
                                        $shopeePaymentMethodMap = array();
                                        $payMethodSql = "SELECT id, name FROM " . PAY_MTHD_SHOPEE . " WHERE status='A'";
                                        $payMethodRst = mysqli_query($finance_connect, $payMethodSql);
                                        if ($payMethodRst) {
                                            while ($payMethodRow = $payMethodRst->fetch_assoc()) {
                                                $payMethodId = isset($payMethodRow['id']) ? trim((string) $payMethodRow['id']) : '';
                                                if ($payMethodId !== '') {
                                                    $shopeePaymentMethodMap[$payMethodId] = isset($payMethodRow['name']) ? (string) $payMethodRow['name'] : '';
                                                }
                                            }
                                        } else {
                                            error_log("Failed to load Shopee payment methods: " . mysqli_error($finance_connect) . ". SQL: " . $payMethodSql);
                                        }

                                        $orderSN = 1;
                                        foreach ($orderRows as $orderRow) {
                                            $orderId = isset($orderRow['id']) ? (int) $orderRow['id'] : 0;
                                            $orderNo = isset($orderRow['orderID']) ? $orderRow['orderID'] : '';
                                            $orderDate = isset($orderRow['date']) ? $orderRow['date'] : '';
                                            $receivedDate = isset($orderRow['received_date']) ? $orderRow['received_date'] : '';
                                            $orderPackage = commonResolvePackageNamesFromCsv(isset($orderRow['package']) ? $orderRow['package'] : '', $connect);
                                            $buyerPayMethodRaw = isset($orderRow['buyer_pay_meth']) ? (string) $orderRow['buyer_pay_meth'] : '';
                                            $buyerPayMethodIds = array_values(array_filter(array_map('trim', explode(',', $buyerPayMethodRaw)), 'strlen'));
                                            $buyerPayMethodNames = array();
                                            foreach ($buyerPayMethodIds as $buyerPayMethodId) {
                                                if (isset($shopeePaymentMethodMap[$buyerPayMethodId]) && $shopeePaymentMethodMap[$buyerPayMethodId] !== '') {
                                                    $buyerPayMethodNames[] = $shopeePaymentMethodMap[$buyerPayMethodId];
                                                } else {
                                                    $buyerPayMethodNames[] = $buyerPayMethodId;
                                                }
                                            }
                                            $buyerPayMethod = !empty($buyerPayMethodNames) ? implode(', ', $buyerPayMethodNames) : '';
                                            $orderFees = isset($orderRow['fees']) ? $orderRow['fees'] : '0.00';
                                            $finalAmount = isset($orderRow['final_amt']) ? $orderRow['final_amt'] : '0.00';
                                            ?>
                                            <tr>
                                                <td><?= $orderSN++ ?></td>
                                                <td>
                                                    <a class="btn btn-sm btn-rounded btn-primary" style="white-space:nowrap;"
                                                       href="<?= $SITEURL . '/shopee/shopee_cust_info.php?id=' . (int) $dataId . '&act=' . $act_2 . '&open_order_id=' . $orderId ?>">
                                                        Show Order Detail
                                                    </a>
                                                </td>
                                                <td><?= htmlspecialchars((string) $orderNo, ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars((string) $orderDate, ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars((string) $receivedDate, ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars((string) $orderPackage, ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= htmlspecialchars((string) $buyerPayMethod, ENT_QUOTES, 'UTF-8') ?></td>
                                                <td><?= commonFormatAmountRm($orderFees) ?></td>
                                                <td><?= commonFormatAmountRm($finalAmount) ?></td>
                                            </tr>
                                        <?php }
                                    } else { ?>
                                        <tr>
                                            <td colspan="9" class="text-center">No order records found.</td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                                <tfoot>
                                        <tr>
                                            <th colspan="8" class="text-end">Sub-Total (RM)</th>
                                            <th><?= commonFormatAmountRm($sumFinalAmount) ?></th>
                                        </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <?php } ?>
                </form>

                <?php
                if ($dataId) {
                    $customerLogReturnUrl = $SITEURL . '/shopee/shopee_cust_info.php?id=' . (int) $dataId;
                    if ($act !== '') {
                        $customerLogReturnUrl .= '&act=' . urlencode((string) $act);
                    }

                    $customerLogContext = urlResolveUserRecordLogContext($connect, $connect, array(
                        'customer_id' => (int) $dataId,
                        'customer_column' => 'shopee_cust_id',
                        'customer_label' => isset($row['buyer_username']) ? $row['buyer_username'] : '',
                        'return_url' => $customerLogReturnUrl,
                        'ajax_url' => $SITEURL . '/users/user_record_log.php',
                        'customer_only' => true,
                    ));

                    // Kept on the page until the timeline has been checked against live data,
                    // but hidden: it renders nothing the reader can reach.
                    echo '<div class="customer-original-log" hidden aria-hidden="true">';
                    urlRenderUserRecordLogModule($connect, $connect, array(
                        'table_name' => USER_RECORD_LOG,
                        'context' => $customerLogContext,
                        'section_heading' => 'User Record Log',
                        'show_scope_note' => true,
                        'approval_panel_html' => isset($shopeeUserRecordLogApproval['panel_html']) ? $shopeeUserRecordLogApproval['panel_html'] : '',
                        'approval_record_id' => isset($shopeeUserRecordLogApproval['approval_record_id']) ? $shopeeUserRecordLogApproval['approval_record_id'] : 0,
                        'approval_request_id' => isset($shopeeUserRecordLogApproval['approval_request_id']) ? $shopeeUserRecordLogApproval['approval_request_id'] : 0,
                        'approval_action_url' => isset($shopeeUserRecordLogApproval['action_url']) ? $shopeeUserRecordLogApproval['action_url'] : '',
                    ));
                    echo '</div>';
                }
                if ($dataId && isset($row['id']) && isActionAllowed($pageAction, $pinAccess)) {
                    customerTimelineRenderCustomerPreview($connect, 'shopee', (int) $dataId, $canManageCustomerRecords);
                }
                ?>

            </div>
        </div>
    </div>

    <?php
    /*
         oufei 20231014
         common.fun.js
         function(title, subtitle, page name, ajax url path, redirect path, action)
         to show action dialog after finish certain action (eg. edit)
     */
    if (isset($_SESSION['tempValConfirmBox'])) {
        unset($_SESSION['tempValConfirmBox']);
        echo $clearLocalStorage;
        echo '<script>confirmationDialog("","","' . $pageTitle . '","","' . $redirectPage . '","' . $act . '");</script>';
    }
    ?>

    <script>
        // Always release all loaders, with multiple fallbacks.
        (function () {
            function releaseLoader() {
                var preloaders = document.querySelectorAll('.pre-load-center');
                var covers = document.querySelectorAll('.page-load-cover');

                for (var i = 0; i < preloaders.length; i++) {
                    preloaders[i].style.display = 'none';
                }
                for (var j = 0; j < covers.length; j++) {
                    covers[j].style.display = 'block';
                }
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', function () {
                    setTimeout(releaseLoader, 10);
                });
            } else {
                setTimeout(releaseLoader, 10);
            }

            window.addEventListener('load', releaseLoader);
            setTimeout(releaseLoader, 1500);
        })();
    </script>

    <?php
    echo customerTagRenderManager(
        $connect,
        $shopeeCustomerTagPlatform,
        $shopeeCustomerTagCustomerId,
        $pageTitle,
        $shopeeCustomerTagDisplayName,
        array(
            'allow_manage' => isActionAllowed('Edit', $pinAccess) && $act !== 'I',
            'ui_state' => $shopeeCustomerTagState,
            'active_tags' => $shopeeCustomerActiveTags,
            'reset_draft_on_load' => ($act === 'I' && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'GET'),
            'draft_token' => $shopeeCustomerTagDraftToken,
        )
    );
    ?>
    <script>
        <?php include "../js/shopee_cust_info.js" ?>

        //Initial Page And Action Value
        const page = "<?= $pageTitle ?>";
        const action = "<?php echo isset($act) ? $act : ''; ?>";
        const currentRecordId = <?= isset($dataId) && (int) $dataId > 0 ? (int) $dataId : 0 ?>;
        const pageStateAction = currentRecordId > 0 ? ((action || 'View') + ':' + currentRecordId) : action;

        function setShopeeCustomerFormAutofocus(currentAction) {
            if (currentAction !== 'I' && currentAction !== 'E') {
                return;
            }

            var $firstInput = jQuery('#SCRForm')
                .find("input[type='text']:visible:enabled:not(:checkbox,:radio,:hidden,[readonly]), textarea:visible:enabled:not(:hidden,[readonly]), input[type='number']:visible:enabled:not(:hidden,[readonly])")
                .filter(function () {
                    return jQuery.trim(jQuery(this).val()) === '';
                })
                .first();

            if (!$firstInput.length) {
                $firstInput = jQuery('#SCRForm').find("input[type='text']:visible:enabled:not(:checkbox,:radio,:hidden,[readonly]), textarea:visible:enabled:not(:hidden,[readonly]), input[type='number']:visible:enabled:not(:hidden,[readonly])").first();
            }

            if ($firstInput.length) {
                $firstInput.trigger('focus');
            }

            window.scrollTo(0, 0);
        }

        if (typeof checkCurrentPage === 'function') checkCurrentPage(page, pageStateAction);
        if (typeof centerAlignment === 'function') centerAlignment("SCRformContainer");
        setShopeeCustomerFormAutofocus(action);
        if (typeof setButtonColor === 'function') setButtonColor();
    </script>
</body>

</html>
