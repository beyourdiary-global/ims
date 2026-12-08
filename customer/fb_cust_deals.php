<?php
ob_start();

$pageTitle = "Facebook Customer Record (Deals)";
$currentPagePin = 75;
$disablePinGroupPageTitleSync = true;

include_once '../menuHeader.php';
include_once '../checkCurrentPagePin.php';
include_once ROOT . '/include/customer_tag.php';
$pageTitle = getPinGroupNameById($connect, $currentPagePin);
$pinAccess = checkCurrentPin($connect, $pageTitle);
include_once ROOT . '/include/user_record_log.php';
include_once ROOT . '/include/customer_timeline_preview.php';

$tblName = FB_CUST_DEALS;

$dataId = (int) input('id');
$act = input('act');
$pageAction = getPageAction($act);


$redirectPage = $SITEURL . '/customer/fb_cust_deals_table.php';
$redirectLink = ("<script>location.href = '$redirectPage';</script>");
$clearLocalStorage = '<script>clearLocalStoragePreservingCustomerRecordFilters();</script>';

// to display data to input
if ($dataId) { //edit/remove/view
    $result = getData('*', "id = '$dataId'", 'LIMIT 1', $tblName, $connect);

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
        'facebook',
        (int) $row['id'],
        $SITEURL . '/customer/fb_cust_deals.php?id=' . (int) $row['id'] . (trim((string) $act) !== '' ? '&act=' . urlencode((string) $act) : '')
    );
}

// Adding, editing, deleting an entry and rewriting the Summary all live in the timeline
// now, so it needs the same right the old log module needed to show its form.
$canManageCustomerRecords = isActionAllowed($pageAction, $pinAccess) && $act !== 'I';
if (isset($row['id']) && $act !== 'I') {
    customerTimelineHandleEntryPost(
        $connect,
        'facebook',
        (int) $row['id'],
        $SITEURL . '/customer/fb_cust_deals.php?id=' . (int) $row['id'],
        $canManageCustomerRecords
    );
}

$facebookCustomerPageUrl = $SITEURL . '/customer/fb_cust_deals.php?id=' . (int) $dataId;
$facebookUserRecordLogApproval = orderDeleteApprovalPrepareUserRecordLogCustomerPage(
    $connect,
    (int) $dataId,
    $pageTitle,
    $facebookCustomerPageUrl
);

if (!($dataId) && !($act)) {
    renderNotificationScript('Invalid action.', 'error', $redirectPage);

}

if ($dataId && numberInput('open_order_id') !== '') {
    $openOrderId = (int) numberInput('open_order_id');
    if ($openOrderId > 0) {
        $customerName = isset($row['name']) ? trim((string) $row['name']) : '';
        $customerFbLink = isset($row['fb_link']) ? trim((string) $row['fb_link']) : '';

        $orderWhere = "id='" . $openOrderId . "' AND status='A'";
        if ($customerName !== '') {
            $orderWhere .= " AND name='" . mysqli_real_escape_string($finance_connect, $customerName) . "'";
            if ($customerFbLink !== '') {
                $orderWhere .= " AND fb_link='" . mysqli_real_escape_string($finance_connect, $customerFbLink) . "'";
            }
        } else {
            $orderWhere .= " AND 1=0";
        }

        $orderRst = getData('id,name,fb_link', $orderWhere, 'LIMIT 1', FB_ORDER_REQ, $finance_connect);
        if ($orderRst && $orderRst->num_rows > 0) {
            $orderRow = $orderRst->fetch_assoc();
            $orderNo = '#'. $openOrderId;
            if (!empty($orderRow['name'])) {
                $orderNo .= ' - ' . $orderRow['name'];
            }
            $log = [
                'log_act' => 'View',
                'cdate' => $cdate,
                'ctime' => $ctime,
                'uid' => USER_ID,
                'cby' => USER_ID,
                'query_rec' => "order_id=" . $openOrderId,
                'query_table' => FB_ORDER_REQ,
                'act_msg' => USER_NAME . " opened Facebook order detail [<b>" . $orderNo . "</b>] from <b><i>" . $pageTitle . "</i></b>.",
                'page' => $pageTitle,
                'connect' => $connect,
            ];
            audit_log($log);

            echo "<script>location.href='" . $SITEURL . "/finance/fb_order_req.php?id=" . $openOrderId . "&act=E';</script>";
            exit;
        }
    }
}

$facebookCustomerTagPlatform = 'facebook';
$facebookCustomerTagCustomerId = (isset($row['id']) ? (int) $row['id'] : 0);
$facebookCustomerTagDisplayName = isset($row['name']) ? trim((string) $row['name']) : '';
$facebookCustomerTagDraftToken = customerTagResolveDraftToken($act);
$facebookCustomerFreshAddPage = ($act === 'I' && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'GET' && !customerTagIsAjaxRequest());
customerTagResetDraftOnFreshAddPage($facebookCustomerTagPlatform, $act, $facebookCustomerTagDraftToken);
$facebookCustomerTagState = array();
if ($facebookCustomerFreshAddPage) {
    customerTagClearDraftTags($facebookCustomerTagPlatform, $facebookCustomerTagDraftToken);
}
$facebookCustomerTagState = customerTagHandlePost($connect, $facebookCustomerTagPlatform, $facebookCustomerTagCustomerId, $pageTitle, $facebookCustomerTagDisplayName, $facebookCustomerTagDraftToken);
$facebookCustomerActiveTags = $facebookCustomerFreshAddPage ? array() : customerTagGetDisplayTags($connect, $facebookCustomerTagPlatform, $facebookCustomerTagCustomerId, $facebookCustomerTagDraftToken);
$facebookCustomerDraftTagIds = customerTagExtractTagIds($facebookCustomerActiveTags);
$facebookMemberPointStickyUrl = '';
$facebookMemberPointStickyCount = 0;
$facebookMemberPointAccess = checkPinByGroupId($connect, 162);
if (isActionAllowed('View', $facebookMemberPointAccess) && isset($dataExisted) && !empty($dataId) && $act !== 'I' && isset($row['id']) && (int) $row['id'] > 0) {
    $facebookMemberPointSnapshot = memberPointBuildCustomerSnapshot($connect, $finance_connect, 'facebook', (int) $row['id'], $row);
    $facebookMemberPointStickyCount = isset($facebookMemberPointSnapshot['summary']['active_points']) ? (int) $facebookMemberPointSnapshot['summary']['active_points'] : 0;
    $facebookMemberPointStickyUrl = $SITEURL . '/customer/member_point.php?platform=facebook&customer_id=' . (int) $row['id'];
}

$facebookCustomerLabelMeta = array();
$facebookCustomerLabelDisplayHtml = '';
if (isset($dataExisted) && !empty($dataId) && $act !== 'I' && isset($row['id']) && (int) $row['id'] > 0) {
    $facebookCustomerLabelMap = customerLabelGetCustomerLabelMap($connect, 'facebook', array((int) $row['id']));
    $facebookCustomerLabelMeta = isset($facebookCustomerLabelMap[(int) $row['id']]) ? $facebookCustomerLabelMap[(int) $row['id']] : array();
    $facebookCustomerLabelDisplayHtml = customerLabelRenderPageHeader($facebookCustomerLabelMeta);
}

if (post('actionBtn')) {
    $action = post('actionBtn');

    $fcb_name = postSpaceFilter('fcb_name');
    $fcb_link = postSpaceFilter('fcb_link');
    $fcb_ctc = postSpaceFilter('fcb_contact');
    $fcb_pic = (int) postSpaceFilter('fcb_pic_hidden');
    $fcb_country = (int) postSpaceFilter('fcb_country_hidden');
    $fcb_brand = (int) postSpaceFilter('fcb_brand_hidden');
    $fcb_series = (int) postSpaceFilter('fcb_series_hidden');
    $fcb_fbpage = (int) postSpaceFilter('fcb_fbpage_hidden');
    $fcb_channel = (int) postSpaceFilter('fcb_channel_hidden');
    $fcb_rec_name = postSpaceFilter('fcb_rec_name');
    $fcb_rec_ctc = postSpaceFilter('fcb_rec_ctc');
    $fcb_rec_add = postSpaceFilter('fcb_rec_add');
    $fcb_remark = postSpaceFilter('fcb_remark');
    $fcb_birthday_day = postSpaceFilter('fcb_birthday_day');
    $fcb_birthday_month = postSpaceFilter('fcb_birthday_month');
    $fcb_birthday_year = postSpaceFilter('fcb_birthday_year');
    $sqlFcbName = mysqli_real_escape_string($connect, trim((string) $fcb_name));
    $sqlFcbLink = mysqli_real_escape_string($connect, trim((string) $fcb_link));
    $sqlFcbCtc = mysqli_real_escape_string($connect, trim((string) $fcb_ctc));
    $sqlFcbRecName = mysqli_real_escape_string($connect, trim((string) $fcb_rec_name));
    $sqlFcbRecCtc = mysqli_real_escape_string($connect, trim((string) $fcb_rec_ctc));
    $sqlFcbRecAdd = mysqli_real_escape_string($connect, trim((string) $fcb_rec_add));
    $sqlFcbRemark = mysqli_real_escape_string($connect, trim((string) $fcb_remark));
    $fbBirthdayYear = trim((string) $fcb_birthday_year);
    $fbBirthdayMonth = trim((string) $fcb_birthday_month);
    $fbBirthdayDay = trim((string) $fcb_birthday_day);
    // Partial entries (e.g. only the month) are allowed on purpose; a fully
    // entered date must still be a real calendar date.
    $fbBirthdayValid = true;
    if ($fbBirthdayYear !== '' && ((int) $fbBirthdayYear < 1900 || (int) $fbBirthdayYear > (int) date('Y'))) {
        $fbBirthdayValid = false;
    }
    if ($fbBirthdayMonth !== '' && ((int) $fbBirthdayMonth < 1 || (int) $fbBirthdayMonth > 12)) {
        $fbBirthdayValid = false;
    }
    if ($fbBirthdayDay !== '' && ((int) $fbBirthdayDay < 1 || (int) $fbBirthdayDay > 31)) {
        $fbBirthdayValid = false;
    }
    if ($fbBirthdayValid && $fbBirthdayYear !== '' && $fbBirthdayMonth !== '' && $fbBirthdayDay !== ''
        && !checkdate((int) $fbBirthdayMonth, (int) $fbBirthdayDay, (int) $fbBirthdayYear)) {
        $fbBirthdayValid = false;
    }
    // The birthday columns may not exist yet (migration pending). Detect them so a
    // deploy without the DB migration never breaks adding/editing FB customers.
    $fbBirthdayColumnReady = false;
    $fbBirthdayColRst = mysqli_query($connect, "SHOW COLUMNS FROM `" . $tblName . "` LIKE 'birthday_year'");
    if ($fbBirthdayColRst && $fbBirthdayColRst->num_rows > 0) {
        $fbBirthdayColumnReady = true;
    }
    $fbBirthdayInsertCols = $fbBirthdayColumnReady ? ", birthday_year, birthday_month, birthday_day" : '';
    $fbBirthdayInsertVals = $fbBirthdayColumnReady ? (", " . ($fbBirthdayYear !== '' ? (int) $fbBirthdayYear : 'NULL') . ", " . ($fbBirthdayMonth !== '' ? (int) $fbBirthdayMonth : 'NULL') . ", " . ($fbBirthdayDay !== '' ? (int) $fbBirthdayDay : 'NULL')) : '';
    $fbBirthdaySet = $fbBirthdayColumnReady ? (", birthday_year = " . ($fbBirthdayYear !== '' ? (int) $fbBirthdayYear : 'NULL') . ", birthday_month = " . ($fbBirthdayMonth !== '' ? (int) $fbBirthdayMonth : 'NULL') . ", birthday_day = " . ($fbBirthdayDay !== '' ? (int) $fbBirthdayDay : 'NULL')) : '';

    $datafield = $oldvalarr = $chgvalarr = $newvalarr = array();

    switch ($action) {
        case 'addRecord':
        case 'updRecord':

            if (!$fcb_name) {
                $name_err = "Name cannot be empty.";
                break;
            } else if (!$fcb_link) {
                $link_err = "Facebook Link cannot be empty.";
                break;
            } else if (!$fcb_ctc) {
                $contact_err = "Contact cannot be empty.";
                break;
            } else if (!$fcb_pic && $fcb_pic < 1) {
                $pic_err = "Sales Person-In-Charge cannot be empty.";
                break;
            } else if (!$fcb_country && $fcb_country < 1) {
                $country_err = "Country cannot be empty.";
                break;
            } else if (!$fcb_brand && $fcb_brand < 1) {
                $brand_err = "Brand cannot be empty.";
                break;
            } else if (!$fcb_series && $fcb_series < 1) {
                $series_err = "Series cannot be empty.";
                break;
            } else if (!$fcb_fbpage && $fcb_fbpage < 1) {
                $fbpage_err = "Facebook Page cannot be empty.";
                break;
            } else if (!$fcb_channel && $fcb_channel < 1) {
                $channel_err = "Channel cannot be empty.";
                break;
            } else if (!$fcb_rec_name) {
                $rec_name_err = "Receiver Name cannot be empty.";
                break;
            } else if (!$fcb_rec_ctc) {
                $rec_ctc_err = "Receiver Contact cannot be empty.";
                break;
            } else if (!$fcb_rec_add) {
                $rec_add_err = "Receiver Address cannot be empty.";
                break;
            } else if (!$fbBirthdayValid) {
                $birthday_err = "Birthday selection is invalid.";
                break;
            } else if ($action == 'addRecord') {
                try {
                    //check values
                    if ($fcb_name) {
                        array_push($newvalarr, $fcb_name);
                        array_push($datafield, 'name');
                    }
                    if ($fcb_link) {
                        array_push($newvalarr, $fcb_link);
                        array_push($datafield, 'facebook link');
                    }

                    if ($fcb_ctc) {
                        array_push($newvalarr, $fcb_ctc);
                        array_push($datafield, 'contact');
                    }

                    if ($fcb_pic) {
                        array_push($newvalarr, $fcb_pic);
                        array_push($datafield, 'pic');
                    }

                    if ($fcb_country) {
                        array_push($newvalarr, $fcb_country);
                        array_push($datafield, 'country');
                    }

                    if ($fcb_brand) {
                        array_push($newvalarr, $fcb_brand);
                        array_push($datafield, 'brand');
                    }

                    if ($fcb_series) {
                        array_push($newvalarr, $fcb_series);
                        array_push($datafield, 'series');
                    }

                    if ($fcb_fbpage) {
                        array_push($newvalarr, $fcb_fbpage);
                        array_push($datafield, 'fb page');
                    }

                    if ($fcb_channel) {
                        array_push($newvalarr, $fcb_channel);
                        array_push($datafield, 'channel');
                    }

                    if ($fcb_rec_name) {
                        array_push($newvalarr, $fcb_rec_name);
                        array_push($datafield, 'receiver name');
                    }

                    if ($fcb_rec_ctc) {
                        array_push($newvalarr, $fcb_rec_ctc);
                        array_push($datafield, 'receiver contact');
                    }

                    if ($fcb_rec_add) {
                        array_push($newvalarr, $fcb_rec_add);
                        array_push($datafield, 'receiver address');
                    }

                    if ($fcb_remark) {
                        array_push($newvalarr, $fcb_remark);
                        array_push($datafield, 'remark');
                    }

                    if ($fbBirthdayYear !== '' || $fbBirthdayMonth !== '' || $fbBirthdayDay !== '') {
                        array_push($newvalarr, trim($fbBirthdayYear . '-' . $fbBirthdayMonth . '-' . $fbBirthdayDay, '-'));
                        array_push($datafield, 'birthday');
                    }

                    $query = "INSERT INTO " . $tblName . "(name,fb_link,contact,sales_pic,country,brand,series,fb_page,channel,ship_rec_name,ship_rec_add,ship_rec_contact,remark" . $fbBirthdayInsertCols . ",create_by,create_date,create_time) VALUES ('$sqlFcbName','$sqlFcbLink','$sqlFcbCtc','$fcb_pic','$fcb_country','$fcb_brand','$fcb_series','$fcb_fbpage','$fcb_channel','$sqlFcbRecName','$sqlFcbRecAdd','$sqlFcbRecCtc','$sqlFcbRemark'" . $fbBirthdayInsertVals . ",'" . USER_ID . "',curdate(),curtime())";
                    // Execute the query
                    $returnData = mysqli_query($connect, $query);
                    if ($returnData) {
                        $dataId = $connect->insert_id;
                        customerTagApplyDraftTagsToCustomer($connect, $facebookCustomerTagPlatform, $dataId, $pageTitle, $fcb_name, customerTagGetPostedDraftTagIds(), $facebookCustomerTagDraftToken);
                        $_SESSION['tempValConfirmBox'] = true;
                    } else {
                        $errorMsg = mysqli_error($connect);
                        $err1 = "Failed to add record: " . $errorMsg;
                        $act = "F";
                    }
                } catch (Exception $e) {
                    $errorMsg = $e->getMessage();
                    $act = "F";
                }
            } else {
                try {
                    // take old value
                    $result = getData('*', "id = '$dataId'", 'LIMIT 1', $tblName, $connect);
                    $row = $result->fetch_assoc();

                    // check value
                    if ($row['name'] != $fcb_name) {
                        array_push($oldvalarr, $row['name']);
                        array_push($chgvalarr, $fcb_name);
                        array_push($datafield, 'name');
                    }

                    if ($row['fb_link'] != $fcb_link) {
                        array_push($oldvalarr, $row['fb_link']);
                        array_push($chgvalarr, $fb_link);
                        array_push($datafield, 'fb link');
                    }

                    if ($row['contact'] != $fcb_ctc) {
                        array_push($oldvalarr, $row['contact']);
                        array_push($chgvalarr, $fcb_ctc);
                        array_push($datafield, 'contact');
                    }

                    if ($row['sales_pic'] != $fcb_pic) {
                        array_push($oldvalarr, $row['sales_pic']);
                        array_push($chgvalarr, $fcb_pic);
                        array_push($datafield, 'pic');
                    }

                    if ($row['country'] != $fcb_country) {
                        array_push($oldvalarr, $row['country']);
                        array_push($chgvalarr, $fcb_country);
                        array_push($datafield, 'country');
                    }

                    if ($row['brand'] != $fcb_brand) {
                        array_push($oldvalarr, $row['brand']);
                        array_push($chgvalarr, $fcb_brand);
                        array_push($datafield, 'brand');
                    }

                    if ($row['series'] != $fcb_series) {
                        array_push($oldvalarr, $row['series']);
                        array_push($chgvalarr, $fcb_series);
                        array_push($datafield, 'series');
                    }

                    if ($row['fb_page'] != $fcb_fbpage) {
                        array_push($oldvalarr, $row['fb_page']);
                        array_push($chgvalarr, $fcb_fbpage);
                        array_push($datafield, 'fb_page');
                    }

                    if ($row['channel'] != $fcb_channel) {
                        array_push($oldvalarr, $row['channel']);
                        array_push($chgvalarr, $fcb_channel);
                        array_push($datafield, 'channel');
                    }

                    if ($row['ship_rec_name'] != $fcb_rec_name) {
                        array_push($oldvalarr, $row['ship_rec_name']);
                        array_push($chgvalarr, $fcb_rec_name);
                        array_push($datafield, 'shipping receiver name');
                    }

                    if ($row['ship_rec_contact'] != $fcb_rec_ctc) {
                        array_push($oldvalarr, $row['ship_rec_contact']);
                        array_push($chgvalarr, $fcb_rec_ctc);
                        array_push($datafield, 'shipping receiver contact');
                    }

                    if ($row['ship_rec_add'] != $fcb_rec_add) {
                        array_push($oldvalarr, $row['ship_rec_add']);
                        array_push($chgvalarr, $fcb_rec_add);
                        array_push($datafield, 'shipping receiver address');
                    }

                    if ($row['remark'] != $fcb_remark) {
                        array_push($oldvalarr, $row['remark'] == '' ? 'Empty Value' : $row['remark']);
                        array_push($chgvalarr, $fcb_remark == '' ? 'Empty Value' : $fcb_remark);
                        array_push($datafield, 'remark');
                    }

                    // Compare a compact y-m-d summary; missing segments read as ''
                    // so adding/clearing one segment diffs correctly.
                    $fbBirthdayOldSummary = trim(
                        (isset($row['birthday_year']) && $row['birthday_year'] !== null && (string) $row['birthday_year'] !== '' ? (string) (int) $row['birthday_year'] : '')
                        . '-' .
                        (isset($row['birthday_month']) && $row['birthday_month'] !== null && (string) $row['birthday_month'] !== '' ? (string) (int) $row['birthday_month'] : '')
                        . '-' .
                        (isset($row['birthday_day']) && $row['birthday_day'] !== null && (string) $row['birthday_day'] !== '' ? (string) (int) $row['birthday_day'] : ''),
                        '-'
                    );
                    $fbBirthdayNewSummary = trim($fbBirthdayYear . '-' . $fbBirthdayMonth . '-' . $fbBirthdayDay, '-');
                    if ($fbBirthdayColumnReady && $fbBirthdayOldSummary != $fbBirthdayNewSummary) {
                        array_push($oldvalarr, $fbBirthdayOldSummary == '' ? 'Empty Value' : $fbBirthdayOldSummary);
                        array_push($chgvalarr, $fbBirthdayNewSummary == '' ? 'Empty Value' : $fbBirthdayNewSummary);
                        array_push($datafield, 'birthday');
                    }

                    // convert into string
                    $oldval = implode(",", $oldvalarr);
                    $chgval = implode(",", $chgvalarr);
                    $_SESSION['tempValConfirmBox'] = true;

                    if (count($oldvalarr) > 0 && count($chgvalarr) > 0) {
                        $query = "UPDATE " . $tblName . " SET name = '$sqlFcbName', fb_link = '$sqlFcbLink', contact = '$sqlFcbCtc', sales_pic = '$fcb_pic', country = '$fcb_country', brand = '$fcb_brand', series = '$fcb_series', fb_page = '$fcb_fbpage', channel = '$fcb_channel', ship_rec_name = '$sqlFcbRecName', ship_rec_add = '$sqlFcbRecAdd', ship_rec_contact = '$sqlFcbRecCtc', remark ='$sqlFcbRemark'" . $fbBirthdaySet . ", update_date = curdate(), update_time = curtime(), update_by ='" . USER_ID . "' WHERE id = '$dataId'";
                        $returnData = mysqli_query($connect, $query);

                    } else {
                        $act = 'NC';
                    }
                } catch (Exception $e) {
                    $errorMsg = $e->getMessage();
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
                    $log['act_msg'] = actMsgLog($dataId, $datafield, $newvalarr, '', '', $tblName, $pageAction, (isset($returnData) ? '' : $errorMsg));
                } else if ($pageAction == 'Edit') {
                    $log['oldval'] = implodeWithComma($oldvalarr);
                    $log['changes'] = implodeWithComma($chgvalarr);
                    $log['act_msg'] = actMsgLog($dataId, $datafield, '', $oldvalarr, $chgvalarr, $tblName, $pageAction, (isset($returnData) ? '' : $errorMsg));
                }
                audit_log($log);
            }

            break;

        case 'back':
            echo $clearLocalStorage . ' ' . $redirectLink;
            break;
    }
}


if (post('act') == 'D') {
    $id = (int) post('id');
    if ($id) {
        try {
            // take name
            $result = getData('*', "id = '$id'", 'LIMIT 1', $tblName, $connect);
            $row = $result->fetch_assoc();

            $dataId = $row['id'];

            //SET the record status to 'D'
            deleteRecord($tblName, '', $dataId, $fcb_name, $connect, $connect, $cdate, $ctime, $pageTitle);
            $_SESSION['delChk'] = 1;
        } catch (Exception $e) {
            echo 'Message: ' . $e->getMessage();
        }
    }
}

//view
if (($dataId) && !($act) && (USER_ID != '') && ($_SESSION['viewChk'] != 1) && ($_SESSION['delChk'] != 1)) {
    $_SESSION['viewChk'] = 1;

    if (isset($errorExist)) {
        $viewActMsg = USER_NAME . " fail to viewed the data [<b> ID = " . $dataId . "</b> ] from <b><i>$tblName Table</i></b>.";
    } else {
        $viewActMsg = USER_NAME . " viewed the data [<b> ID = " . $dataId . "</b> ] <b>" . $row['name'] . "</b> from <b><i>$tblName Table</i></b>.";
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
    
    <div class="page-load-cover">
        <div class="d-flex flex-column my-3 ms-3">
            <p><a href="<?= $redirectPage ?>">
                    <?= $pageTitle ?>
                </a> <i class="fa-solid fa-chevron-right fa-xs"></i>
                <?php
                echo displayPageAction($act, $pageTitle);
                ?>
            </p>

        </div>

        <div id="formContainer" class="container d-flex justify-content-center">
            <div class="col-6 col-md-6 formWidthAdjust">
                <form id="FORForm" method="post" action="" enctype="multipart/form-data">
                    <input type="hidden" name="customerTagDraftIds" class="customer-tag-draft-input" data-platform="<?= htmlspecialchars($facebookCustomerTagPlatform, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars(implode(',', $facebookCustomerDraftTagIds), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="customerTagDraftToken" value="<?= htmlspecialchars($facebookCustomerTagDraftToken, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="form-group mb-5">
                        <?php $facebookCustomerPageActionTitle = displayPageAction($act, $pageTitle); ?>
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                            <h2 class="mb-0 customer-tag-page-title" data-base-title="<?= htmlspecialchars($facebookCustomerPageActionTitle, ENT_QUOTES, 'UTF-8') ?>">
                                <?php
                                echo customerTagRenderTitle($facebookCustomerPageActionTitle, $facebookCustomerActiveTags);
                                ?>
                            </h2>
                            <?php echo customerTagRenderStickyActions($facebookCustomerTagPlatform, $facebookCustomerTagCustomerId, isActionAllowed('Edit', $pinAccess) && $act !== 'I', array('member_point_url' => $facebookMemberPointStickyUrl, 'member_point_count' => $facebookMemberPointStickyCount)); ?>
                        </div>
                        <?php echo $facebookCustomerLabelDisplayHtml; ?>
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
                                <label class="form-label form_lbl" id="fcb_name_lbl" for="fcb_name">Name<span
                                        class="requireRed">*</span></label>
                                <?php 
                                unset($echoVal);
                                if (isset($row['name']))
                                    $echoVal = $row['name'];
                                ?>
                                <div class="customer-field-with-label">
                                    <input class="form-control" type="text" name="fcb_name" id="fcb_name" value="<?php echo !empty($echoVal) ? $row['name'] : '' ?>" <?php if ($act == '')
                                        echo 'disabled' ?>>
                                    <?php echo customerLabelRenderInlineSegmentationBadge($facebookCustomerLabelMeta); ?>
                                </div>
                                <?php if (isset($name_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $name_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label form_lbl" id="fcb_link_lbl" for="fcb_link">Facebook Link<span
                                        class="requireRed">*</span></label>
                                <?php 
                                unset($echoVal);
                                if (isset($row['fb_link']))
                                    $echoVal = $row['fb_link'];
                                ?>
                                <input class="form-control" type="text" name="fcb_link" id="fcb_link" value="<?php echo !empty($echoVal) ? $row['fb_link'] : '' ?>" <?php if ($act == '')
                                    echo 'disabled' ?>>
                                <?php if (isset($link_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $link_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label form_lbl" id="fcb_contact_lbl" for="fcb_contact">Contact<span
                                        class="requireRed">*</span></label>
                                <input class="form-control" type="number" name="fcb_contact" id="fcb_contact" value="<?php
                                if (isset($dataExisted) && isset($row['contact']) && !isset($fcb_contact)) {
                                    echo $row['contact'];
                                } else if (isset($fcb_contact)) {
                                    echo $fcb_contact;
                                }
                                ?>" <?php if ($act == '')
                                    echo 'disabled' ?>>
                                <?php if (isset($contact_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $contact_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label form_lbl" id="fcb_birthday_lbl" for="fcb_birthday_day">Birthday</label>
                                <?php
                                $fbBdYearValue = isset($row['birthday_year']) && $row['birthday_year'] !== null ? trim((string) $row['birthday_year']) : '';
                                $fbBdMonthValue = isset($row['birthday_month']) && $row['birthday_month'] !== null ? trim((string) $row['birthday_month']) : '';
                                $fbBdDayValue = isset($row['birthday_day']) && $row['birthday_day'] !== null ? trim((string) $row['birthday_day']) : '';
                                if (isset($fcb_birthday_year)) { $fbBdYearValue = $fcb_birthday_year; }
                                if (isset($fcb_birthday_month)) { $fbBdMonthValue = $fcb_birthday_month; }
                                if (isset($fcb_birthday_day)) { $fbBdDayValue = $fcb_birthday_day; }
                                if ($fbBdYearValue === '' && $fbBdMonthValue === '' && $fbBdDayValue === '' && isset($row['birthday']) && !empty($row['birthday']) && substr((string) $row['birthday'], 0, 4) !== '0000') {
                                    $bdParts = explode('-', (string) $row['birthday']);
                                    if (count($bdParts) === 3) {
                                        $fbBdYearValue = (string) (int) $bdParts[0];
                                        $fbBdMonthValue = (string) (int) $bdParts[1];
                                        $fbBdDayValue = (string) (int) $bdParts[2];
                                    }
                                }
                                ?>
                                <div class="d-flex gap-2">
                                    <select class="form-select" name="fcb_birthday_day" id="fcb_birthday_day" <?php if ($act == '')
                                        echo 'disabled' ?>>
                                        <option value="">Day</option>
                                        <?php for ($bdI = 1; $bdI <= 31; $bdI++) { ?>
                                            <option value="<?= $bdI ?>" <?= ((string) $bdI === $fbBdDayValue) ? 'selected' : '' ?>><?= $bdI ?></option>
                                        <?php } ?>
                                    </select>
                                    <select class="form-select" name="fcb_birthday_month" id="fcb_birthday_month" <?php if ($act == '')
                                        echo 'disabled' ?>>
                                        <option value="">Month</option>
                                        <?php for ($bdI = 1; $bdI <= 12; $bdI++) { ?>
                                            <option value="<?= $bdI ?>" <?= ((string) $bdI === $fbBdMonthValue) ? 'selected' : '' ?>><?= $bdI ?></option>
                                        <?php } ?>
                                    </select>
                                    <select class="form-select" name="fcb_birthday_year" id="fcb_birthday_year" <?php if ($act == '')
                                        echo 'disabled' ?>>
                                        <option value="">Year</option>
                                        <?php for ($bdI = (int) date('Y'); $bdI >= 1900; $bdI--) { ?>
                                            <option value="<?= $bdI ?>" <?= ((string) $bdI === $fbBdYearValue) ? 'selected' : '' ?>><?= $bdI ?></option>
                                        <?php } ?>
                                    </select>
                                </div>
                                <?php if (isset($birthday_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $birthday_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>


                        </div>

                    </div>
                    <div class="form-group">
                        <div class="row">
                            <div class="col-md-4 mb-3 autocomplete">
                                <label class="form-label form_lbl" id="fcb_pic_lbl" for="fcb_pic">Sales Person In
                                    Charge<span class="requireRed">*</span></label>
                                <?php
                                if(($act == 'E' || $act == '')){
                                unset($echoVal);

                                if (isset($row['sales_pic']))
                                    $echoVal = $row['sales_pic'];

                                if (isset($echoVal)) {
                                    $user_rst = getData('name', "id = '$echoVal'", '', USR_USER, $connect);
                                    if (!$user_rst) {
                                        // Graceful fallback: keep form usable even when lookup query is unavailable.
                                    }
                                    $user_row = ($user_rst && $user_rst->num_rows > 0) ? $user_rst->fetch_assoc() : array();
                                }
                                ?>
                                <input class="form-control" type="text" name="fcb_pic" id="fcb_pic" <?php if ($act == '')
                                    echo 'disabled' ?> value="<?php echo !empty($echoVal) ? ($user_row['name'] ?? '') : '' ?>">
                                <input type="hidden" name="fcb_pic_hidden" id="fcb_pic_hidden"
                                    value="<?php echo (isset($row['sales_pic'])) ? $row['sales_pic'] : ''; ?>">
                                <?php }?>
                                <?php
                                if(($act == 'I')){
                           
                                    $loggedInUserId = USER_ID; // Assuming USER_ID contains the ID of the logged-in user
                                    $defaultUser = '';
                                
                                    // Retrieve details of the logged-in user
                                    $user_rst = getData('name', "id = '$loggedInUserId'", '', USR_USER, $connect);
                                    if ($user_rst && $user_rst->num_rows > 0) {
                                        $user_row = ($user_rst && $user_rst->num_rows > 0) ? $user_rst->fetch_assoc() : array();
                                        $defaultUser = $user_row['name'];
                                    }
                                    
                                ?>
                                <input class="form-control" type="text" name="fcb_pic" id="fcb_pic" <?php if ($act == '')
                                    echo 'disabled' ?> value="<?php echo $defaultUser ?>">
                                <input type="hidden" name="fcb_pic_hidden" id="fcb_pic_hidden"
                                    value="<?php echo $loggedInUserId ?>">
                                <?php }?>

                                <?php if (isset($pic_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $pic_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="col-md-4 mb-3 autocomplete">
                                <label class="form-label form_lbl" id="fcb_country_lbl" for="fcb_country">Country<span
                                        class="requireRed">*</span></label>
                                <?php
                                unset($echoVal);

                                if (isset($row['country']))
                                    $echoVal = $row['country'];

                                if (isset($echoVal)) {
                                    $country_rst = getData('nicename', "id = '$echoVal'", '', COUNTRIES, $connect);
                                    if (!$country_rst) {
                                        // Graceful fallback: keep form usable even when lookup query is unavailable.
                                    }
                                    $country_row = ($country_rst && $country_rst->num_rows > 0) ? $country_rst->fetch_assoc() : array();
                                }
                                ?>
                                <input class="form-control" type="text" name="fcb_country" id="fcb_country" <?php if ($act == '')
                                    echo 'disabled' ?>
                                        value="<?php echo !empty($echoVal) ? ($country_row['nicename'] ?? '') : '' ?>">
                                <input type="hidden" name="fcb_country_hidden" id="fcb_country_hidden"
                                    value="<?php echo (isset($row['country'])) ? $row['country'] : ''; ?>">


                                <?php if (isset($country_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $country_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>

                            </div>
                            <div class="col-md-4 mb-3 autocomplete">
                                <label class="form-label form_lbl" id="fcb_brand_lbl" for="fcb_brand">Brand<span
                                        class="requireRed">*</span></label>
                                <?php
                                unset($echoVal);

                                if (isset($row['brand']))
                                    $echoVal = $row['brand'];

                                if (isset($echoVal)) {
                                    $brand_rst = getData('name', "id = '$echoVal'", '', BRAND, $connect);
                                    if (!$brand_rst) {
                                        // Graceful fallback: keep form usable even when lookup query is unavailable.
                                    }
                                    $brand_row = ($brand_rst && $brand_rst->num_rows > 0) ? $brand_rst->fetch_assoc() : array();
                                }
                                ?>
                                <input class="form-control" type="text" name="fcb_brand" id="fcb_brand" <?php if ($act == '')
                                    echo 'disabled' ?>
                                        value="<?php echo !empty($echoVal) ? ($brand_row['name'] ?? '') : '' ?>">
                                <input type="hidden" name="fcb_brand_hidden" id="fcb_brand_hidden"
                                    value="<?php echo (isset($row['brand'])) ? $row['brand'] : ''; ?>">


                                <?php if (isset($brand_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $brand_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>

                        </div>
                    </div>
                    <div class="form-group">
                        <div class="row">
                            <div class="col-md-4 mb-3 autocomplete">
                                <label class="form-label form_lbl" id="fcb_fb_page_lbl" for="fcb_fbpage">Facebook
                                    Page<span class="requireRed">*</span></label>
                                <?php
                                unset($echoVal);

                                if (isset($row['fb_page']))
                                    $echoVal = $row['fb_page'];

                                if (isset($echoVal)) {
                                    $fbpage_rst = getData('name', "id = '$echoVal'", '', FB_PAGE_ACC, $finance_connect);
                                    if (!$fbpage_rst) {
                                        // Graceful fallback: keep form usable even when lookup query is unavailable.
                                    }
                                    $fbpage_row = ($fbpage_rst && $fbpage_rst->num_rows > 0) ? $fbpage_rst->fetch_assoc() : array();
                                }
                                ?>
                                <input class="form-control" type="text" name="fcb_fbpage" id="fcb_fbpage" <?php if ($act == '')
                                    echo 'disabled' ?>
                                        value="<?php echo !empty($echoVal) ? $fbpage_row['name'] : '' ?>">
                                <input type="hidden" name="fcb_fbpage_hidden" id="fcb_fbpage_hidden"
                                    value="<?php echo (isset($row['fb_page'])) ? $row['fb_page'] : ''; ?>">


                                <?php if (isset($fbpage_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $fbpage_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="col-md-4 mb-3 autocomplete">
                                <label class="form-label form_lbl" id="fcb_channel_lbl" for="fcb_channel">Channel<span
                                        class="requireRed">*</span></label>
                                <?php
                                unset($echoVal);
                                if (isset($row['channel']))
                                $echoVal = $row['channel'];

                                if (isset($echoVal)) {
                                    $channel_rst = getData('*', "id = '$echoVal'", '', CHANEL_SC_MD, $finance_connect);
                                    if (!$channel_rst) {
                                        // Graceful fallback: keep form usable even when lookup query is unavailable.
                                    }
                                    $channel_row = ($channel_rst && $channel_rst->num_rows > 0) ? $channel_rst->fetch_assoc() : array();
                                }
                              
                                ?>
                                <input class="form-control" type="text" name="fcb_channel" id="fcb_channel" <?php if ($act == '')
                                    echo 'disabled' ?> value="<?php echo !empty($echoVal) ? $channel_row['name'] : '' ?>">
                           <input type="hidden" name="fcb_channel_hidden" id="fcb_channel_hidden"
                                value="<?php echo (isset($row['channel'])) ? $row['channel'] : (isset($channel_row) ? $channel_row['id'] : ''); ?>">



                                <?php if (isset($channel_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $channel_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>
                            <div class="col-md-4 mb-3 autocomplete">
                                <label class="form-label form_lbl" id="fcb_series_lbl" for="fcb_series">Series<span
                                        class="requireRed">*</span></label>
                                <?php
                                unset($echoVal);

                                if (isset($row['series']))
                                    $echoVal = $row['series'];

                                if (isset($echoVal)) {
                                    $series_rst = getData('name', "id = '$echoVal'", '', BRD_SERIES, $connect);
                                    if (!$series_rst) {
                                        // Graceful fallback: keep form usable even when lookup query is unavailable.
                                    }
                                    $series_row = ($series_rst && $series_rst->num_rows > 0) ? $series_rst->fetch_assoc() : array();
                                }
                                ?>
                                <input class="form-control" type="text" name="fcb_series" id="fcb_series" <?php if ($act == '')
                                    echo 'disabled' ?>
                                        value="<?php echo !empty($echoVal) ? $series_row['name'] : '' ?>">
                                <input type="hidden" name="fcb_series_hidden" id="fcb_series_hidden"
                                    value="<?php echo (isset($row['series'])) ? $row['series'] : ''; ?>">


                                <?php if (isset($series_err)) { ?>
                                    <div id="err_msg">
                                        <span class="mt-n1">
                                            <?php echo $series_err; ?>
                                        </span>
                                    </div>
                                <?php } ?>
                            </div>

                        </div>
                        <fieldset class="border p-2 mb-3" style="border-radius: 3px;">
                            <legend class="float-none w-auto p-2">Shipping Receiver Details</legend>
                            <div class="form-group">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label form_lbl" id="fcb_rec_name_lbl"
                                            for="fcb_rec_name">Receiver
                                            Name<span class="requireRed">*</span></label>
                                            <?php 
                                            unset($echoVal);
                                            if (isset($row['ship_rec_name']))
                                            $echoVal = $row['ship_rec_name'];
                                            ?>
                                            <input class="form-control" type="text" name="fcb_rec_name" id="fcb_rec_name" value="<?php echo !empty($echoVal) ? $row['ship_rec_name'] : '' ?>" <?php if ($act == '')echo 'disabled' ?>>       
                                        <?php if (isset($rec_name_err)) { ?>
                                            <div id="err_msg">
                                                <span class="mt-n1">
                                                    <?php echo $rec_name_err; ?>
                                                </span>
                                            </div>
                                        <?php } ?>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label form_lbl" id="fcb_rec_ctc_lbl"
                                            for="fcb_rec_ctc">Receiver
                                            Contact<span class="requireRed">*</span></label>
                                            <?php 
                                        unset($echoVal);

                                        if (isset($row['ship_rec_contact']))
                                            $echoVal = $row['ship_rec_contact'];
                                        ?>
                                        <input class="form-control" type="number" name="fcb_rec_ctc" id="fcb_rec_ctc" value="<?php echo !empty($echoVal) ? $row['ship_rec_contact'] : '' ?>" <?php if ($act == '')
                                            echo 'disabled' ?>>
                                        <?php if (isset($rec_ctc_err)) { ?>
                                            <div id="err_msg">
                                                <span class="mt-n1">
                                                    <?php echo $rec_ctc_err; ?>
                                                </span>
                                            </div>
                                        <?php } ?>
                                    </div>
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label form_lbl" id="fcb_rec_add_lbl"
                                            for="fcb_rec_add">Receiver
                                            Address<span class="requireRed">*</span></label>
                                            <?php 
                                        unset($echoVal);

                                        if (isset($row['ship_rec_add']))
                                            $echoVal = $row['ship_rec_add'];
                                        ?>
                                        <input class="form-control" type="text" name="fcb_rec_add" id="fcb_rec_add" value="<?php echo !empty($echoVal) ? $row['ship_rec_add'] : '' ?>" <?php if ($act == '')
                                            echo 'disabled' ?>>
                                        <?php if (isset($rec_add_err)) { ?>
                                            <div id="err_msg">
                                                <span class="mt-n1">
                                                    <?php echo $rec_add_err; ?>
                                                </span>
                                            </div>
                                        <?php } ?>
                                    </div>

                                </div>
                            </div>
                        </fieldset>

                        <div class="form-group mb-3">
                            <label class="form-label form_lbl" id="fcb_remark_lbl" for="fcb_remark">Remark</label>
                            <textarea class="form-control" name="fcb_remark" id="fcb_remark" rows="3" <?php if ($act == '')
                                echo 'disabled' ?>><?php if (isset($dataExisted) && isset($row['remark']))
                                echo $row['remark'] ?></textarea>
                            <?php echo commonRenderCreateUpdateInfo(isset($row) ? $row : array(), $connect, isset($act) ? $act : ''); ?>
                            </div>

                            <?php
                            if ($dataId) {
                                $orderRows = array();
                                $sumFinalAmount = 0.00;
                                $customerName = isset($row['name']) ? trim((string) $row['name']) : '';
                                $customerFbLink = isset($row['fb_link']) ? trim((string) $row['fb_link']) : '';

                                if ($customerName !== '') {
                                    $orderWhere = "status='A' AND name='" . mysqli_real_escape_string($finance_connect, $customerName) . "'";
                                    if ($customerFbLink !== '') {
                                        $orderWhere .= " AND fb_link='" . mysqli_real_escape_string($finance_connect, $customerFbLink) . "'";
                                    }

                                    $orderSql = "SELECT * FROM " . FB_ORDER_REQ . " WHERE " . $orderWhere . " ORDER BY id DESC";
                                    $orderRst = mysqli_query($finance_connect, $orderSql);
                                    if ($orderRst && $orderRst->num_rows > 0) {
                                        while ($orderRow = $orderRst->fetch_assoc()) {
                                            $orderRows[] = $orderRow;
                                            $sumFinalAmount += (float) (isset($orderRow['price']) ? $orderRow['price'] : 0);
                                        }
                                    } else if (!$orderRst) {
                                        error_log("Facebook order list query failed: " . mysqli_error($finance_connect) . " SQL: " . $orderSql);
                                    }
                                }
                            ?>
                            <div class="form-group mt-3">
                                <h5 class="mb-3">Order Records</h5>
                                <div class="table-responsive">
                                    <table class="table table-striped table-bordered mb-0" id="fcb_order_tbl">
                                        <thead>
                                            <tr>
                                                <th width="60">S/N</th>
                                                <th width="200">Action</th>
                                                <th>Order ID</th>
                                                <th>Purchase Date</th>
                                                <th>Received Date</th>
                                                <th>Package</th>
                                                <th>Buyer Payment Method</th>
                                                <th>Charges &amp; Fees</th>
                                                <th>Final Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!empty($orderRows)) {
                                                $orderSN = 1;
                                                $packageNameCache = [];
                                                $paymentMethodNameCache = [];
                                                foreach ($orderRows as $orderRow) {
                                                    $orderId = isset($orderRow['id']) ? (int) $orderRow['id'] : 0;
                                                    $orderNo = 'FB-' . $orderId;
                                                    $orderDate = isset($orderRow['create_date']) ? $orderRow['create_date'] : '';
                                                    $receivedDate = isset($orderRow['received_date']) ? $orderRow['received_date'] : '';
                                                    
                                                    $packageCsv = isset($orderRow['package']) ? $orderRow['package'] : '';
                                                    if (!array_key_exists($packageCsv, $packageNameCache)) {
                                                        $packageNameCache[$packageCsv] = commonResolvePackageNamesFromCsv($packageCsv, $connect);
                                                    }
                                                    $orderPackage = $packageNameCache[$packageCsv];
                                                    
                                                    $payMethodKey = isset($orderRow['pay_method']) ? $orderRow['pay_method'] : '';
                                                    if (!array_key_exists($payMethodKey, $paymentMethodNameCache)) {
                                                        $paymentMethodNameCache[$payMethodKey] = commonResolvePaymentMethodName($payMethodKey, $finance_connect);
                                                    }
                                                    $buyerPayMethod = $paymentMethodNameCache[$payMethodKey];
                                                    
                                                    $orderFees = '0.00';
                                                    $finalAmount = isset($orderRow['price']) ? $orderRow['price'] : '0.00';
                                                    ?>
                                                    <tr>
                                                        <td><?= $orderSN++ ?></td>
                                                        <td>
                                                            <a class="btn btn-sm btn-rounded btn-primary" style="white-space:nowrap;"
                                                               href="<?= $SITEURL . '/customer/fb_cust_deals.php?id=' . (int) $dataId . '&act=' . $act_2 . '&open_order_id=' . $orderId ?>">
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
                    $customerLogReturnUrl = $SITEURL . '/customer/fb_cust_deals.php?id=' . (int) $dataId;
                    if ($act !== '') {
                        $customerLogReturnUrl .= '&act=' . urlencode((string) $act);
                    }

                    $customerLogContext = urlResolveUserRecordLogContext($connect, $connect, array(
                        'customer_id' => (int) $dataId,
                        'customer_column' => 'facebook_cust_id',
                        'customer_label' => isset($row['name']) ? $row['name'] : '',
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
                        'approval_panel_html' => isset($facebookUserRecordLogApproval['panel_html']) ? $facebookUserRecordLogApproval['panel_html'] : '',
                        'approval_record_id' => isset($facebookUserRecordLogApproval['approval_record_id']) ? $facebookUserRecordLogApproval['approval_record_id'] : 0,
                        'approval_request_id' => isset($facebookUserRecordLogApproval['approval_request_id']) ? $facebookUserRecordLogApproval['approval_request_id'] : 0,
                        'approval_action_url' => isset($facebookUserRecordLogApproval['action_url']) ? $facebookUserRecordLogApproval['action_url'] : '',
                    ));
                    echo '</div>';
                }
                if ($dataId && isset($row['id']) && isActionAllowed($pageAction, $pinAccess)) {
                    customerTimelineRenderCustomerPreview($connect, 'facebook', (int) $dataId, $canManageCustomerRecords);
                }
                ?>

                <div class="form-group mt-5 d-flex justify-content-center flex-md-row flex-column mobile-sticky-form-actions-target">
                    <?php
                    switch ($act) {
                        case 'I':
                            echo '<button class="btn btn-lg btn-rounded btn-primary mx-2 mb-2 submitBtn" form="FORForm" name="actionBtn" id="actionBtn" value="addRecord">Add Record</button>';
                            break;
                        case 'E':
                            echo '<button class="btn btn-lg btn-rounded btn-primary mx-2 mb-2 submitBtn" form="FORForm" name="actionBtn" id="actionBtn" value="updRecord">Edit Record</button>';
                            break;
                    }
                    ?>
                    <button class="btn btn-lg btn-rounded btn-primary mx-2 mb-2 cancel" form="FORForm" name="actionBtn" id="actionBtn" value="back">Back</button>
                </div>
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
    <?php
    echo customerTagRenderManager(
        $connect,
        $facebookCustomerTagPlatform,
        $facebookCustomerTagCustomerId,
        $pageTitle,
        $facebookCustomerTagDisplayName,
        array(
            'allow_manage' => isActionAllowed('Edit', $pinAccess) && $act !== 'I',
            'ui_state' => $facebookCustomerTagState,
            'active_tags' => $facebookCustomerActiveTags,
            'reset_draft_on_load' => ($act === 'I' && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'GET'),
            'draft_token' => $facebookCustomerTagDraftToken,
        )
    );
    ?>
    <script>
        const page = "<?= $pageTitle ?>";
        const action = "<?php echo isset($act) ? $act : ' '; ?>";

        checkCurrentPage(page, action);
        setButtonColor();
        preloader(300, action);

    </script>
    <script>
        // js/fb_cust_deals.js is a real static file, so PHP short tags written inside it would be
        // shipped to the browser as dead text and every autocomplete would silently do nothing.
        // Hand everything it needs over through this config object instead.
        window.fbCustDealsConfig = {
            siteUrl: <?= json_encode(rtrim((string) $SITEURL, '/'), JSON_UNESCAPED_SLASHES) ?>,
            tables: {
                pic: <?= json_encode(USR_USER) ?>,
                country: <?= json_encode(COUNTRIES) ?>,
                brand: <?= json_encode(BRAND) ?>,
                series: <?= json_encode(BRD_SERIES) ?>,
                fbpage: <?= json_encode(FB_PAGE_ACC) ?>,
                channel: <?= json_encode(CHANEL_SC_MD) ?>
            }
        };
    </script>
    <script src="<?= htmlspecialchars($SITEURL . '/js/fb_cust_deals.js?v=' . (int) @filemtime(ROOT . '/js/fb_cust_deals.js'), ENT_QUOTES, 'UTF-8') ?>"></script>

</body>

</html>
