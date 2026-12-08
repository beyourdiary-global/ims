<?php
$currentPagePin = 38;
$pageTitle = "Customer Info";

include '../menuHeader.php';
include '../checkCurrentPagePin.php';
include_once ROOT . '/include/user_record_log.php';
include_once ROOT . '/include/customer_timeline_preview.php';
$pageTitle = getPinGroupNameById($connect, $currentPagePin);

$tblName = CUS_INFO;

if (!function_exists('cusInfoResolveUrbanismIcByName')) {
    function cusInfoResolveUrbanismIcByName($connect, $customerName)
    {
        $customerName = strtolower(trim((string) $customerName));
        if (!($connect instanceof mysqli) || $customerName === '') {
            return '';
        }

        $safeName = mysqli_real_escape_string($connect, $customerName);
        $sql = "SELECT `ic` FROM `" . URBAN_CUST_REG . "`
            WHERE LOWER(TRIM(`name`)) = '" . $safeName . "'
              AND `status` = 'A'
            ORDER BY `id` DESC
            LIMIT 1";
        $result = mysqli_query($connect, $sql);
        if (!$result || !($row = mysqli_fetch_assoc($result))) {
            return '';
        }

        return trim((string) ($row['ic'] ?? ''));
    }
}

if (!function_exists('cusInfoParseIcBirthday')) {
    function cusInfoParseIcBirthday($icValue)
    {
        $digits = preg_replace('/\D+/', '', (string) $icValue);
        if (strlen($digits) < 6) {
            return null;
        }

        $yy = (int) substr($digits, 0, 2);
        $month = (int) substr($digits, 2, 2);
        $day = (int) substr($digits, 4, 2);
        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }

        return array(
            'year' => $yy >= 30 ? (1900 + $yy) : (2000 + $yy),
            'month' => $month,
            'day' => $day,
        );
    }
}

//Current Page Action And Data ID
$dataId = !empty(input('id')) ? (int) input('id') : (int) post('id');
$act = !empty(input('act')) ? input('act') : post('act');
$actionBtnValue = ($act === 'I') ? 'addData' : 'updData';

//Page Redirect Link , Clean LocalStorage , Error Alert Msg 
$redirectPage = $SITEURL . '/customer/customerInfoTable.php';
$redirectLink = ("<script>location.href = '$redirectPage';</script>");
$clearLocalStorage = '<script>clearLocalStoragePreservingCustomerRecordFilters();</script>';

//Check a current page pin is exist or not
$pageAction = getPageAction($act);
$pageActionTitle = $pageAction . " " . $pageTitle;
$pinAccess = checkCurrentPin($connect, $pageTitle);

//Checking The Page ID , Action , Pin Access Exist Or Not
if (!($dataId) && !($act) || !isActionAllowed($pageAction, $pinAccess))
    echo $redirectLink;

//Get The Data From Database
$result = getData('*', "id = '$dataId'", '', $tblName, $connect);

//Checking Data Error When Retrieved From Database
if ($act != 'I' && (!$result || !($row = $result->fetch_assoc()))) {
    $errorExist = 1;
    $_SESSION['tempValConfirmBox'] = true;
    $act = "F";
}

if (isset($row['id']) && isActionAllowed($pageAction, $pinAccess)) {
    customerTimelineHandleFollowUpReviewPost(
        $connect,
        'customer_info',
        (int) $row['id'],
        $SITEURL . '/customer/customerInfo.php?id=' . (int) $row['id'] . (trim((string) $act) !== '' ? '&act=' . urlencode((string) $act) : '')
    );
}

// Adding, editing, deleting an entry and rewriting the Summary all live in the timeline
// now, so it needs the same right the old log module needed to show its form.
$canManageCustomerRecords = isActionAllowed($pageAction, $pinAccess) && $act !== 'I';
if (isset($row['id']) && $act !== 'I') {
    customerTimelineHandleEntryPost(
        $connect,
        'customer_info',
        (int) $row['id'],
        $SITEURL . '/customer/customerInfo.php?id=' . (int) $row['id'],
        $canManageCustomerRecords
    );
}

$customerInfoPageUrl = $SITEURL . '/customer/customerInfo.php?id=' . (int) $dataId;
$customerInfoUserRecordLogApproval = orderDeleteApprovalPrepareUserRecordLogCustomerPage(
    $connect,
    (int) $dataId,
    $pageTitle,
    $customerInfoPageUrl
);

//Delete Data
if ($act == 'D') {
    deleteRecord($tblName, '', $dataId, $row['name'] ." ". $row['last_name'], $connect, $connect, $cdate, $ctime, $pageTitle); 
    $_SESSION['delChk'] = 1;
}

//View Data
if ($dataId && !$act && USER_ID && !$_SESSION['viewChk'] && !$_SESSION['delChk']) {

    $_SESSION['viewChk'] = 1;

    if (isset($errorExist)) {
        $viewActMsg = USER_NAME . " fail to viewed the data [<b> ID = " . $dataId . "</b> ] from <b><i>$tblName Table</i></b>.";
    } else {
        $viewActMsg = USER_NAME . " viewed the data [<b> ID = " . $dataId . "</b> ] <b>" .  $row['name'] . " " . $row['last_name'] . "</b> from <b><i>$tblName Table</i></b>.";
    }

    $log = [
        'log_act' => $pageAction,
        'cdate'   => $cdate,
        'ctime'   => $ctime,
        'uid'     => USER_ID,
        'cby'     => USER_ID,
        'act_msg' => $viewActMsg,
        'page'    => $pageTitle,
        'connect' => $connect,
    ];

    audit_log($log);
}

//Edit And Add Data
if (post('actionBtn')) {

    $action = post('actionBtn');

    switch ($action) {
        case 'addData':
        case 'updData':

            $cusFirstName = postSpaceFilter('cusFirstName');
            $cusLastName = postSpaceFilter('cusLastName');
            $cusGender = postSpaceFilter('cusGender');
            $cusEmail = postSpaceFilter('cusEmail');
            $cusBirthdayYear = trim((string) postSpaceFilter('cusBirthdayYear'));
            $cusBirthdayMonth = trim((string) postSpaceFilter('cusBirthdayMonth'));
            $cusBirthdayDay = trim((string) postSpaceFilter('cusBirthdayDay'));

            // 三个字段都为空时，按姓名去 Urbanism Member 取 IC，用 IC 前 6 位自动带出生日
            if ($cusBirthdayYear === '' && $cusBirthdayMonth === '' && $cusBirthdayDay === '') {
                $autoIc = cusInfoResolveUrbanismIcByName($connect, $cusFirstName);
                if ($autoIc !== '') {
                    $autoBirthday = cusInfoParseIcBirthday($autoIc);
                    if (is_array($autoBirthday)) {
                        $cusBirthdayYear = (string) $autoBirthday['year'];
                        $cusBirthdayMonth = (string) $autoBirthday['month'];
                        $cusBirthdayDay = (string) $autoBirthday['day'];
                    }
                }
            }

            // 兼容旧的 birthday(DATE) 字段：三件齐全时才拼日期，否则置零日期
            $cusBirthday = '0000-00-00';
            if ($cusBirthdayYear !== '' && $cusBirthdayMonth !== '' && $cusBirthdayDay !== '') {
                $cusBirthday = sprintf('%04d-%02d-%02d', (int) $cusBirthdayYear, (int) $cusBirthdayMonth, (int) $cusBirthdayDay);
            }
            $cusPhoneCode2 = postSpaceFilter('cusPhoneCode');
            $cusPhoneCode = str_replace('+', '', $cusPhoneCode2);
            $cusPhoneNum = postSpaceFilter('cusPhoneNum');
            $shippingFirstName = postSpaceFilter('shippingFirstName');
            $shippingLastName = postSpaceFilter('shippingLastName');
            $shippingContactNum = postSpaceFilter('shippingContactNum');
            $company = postSpaceFilter('company');
            $address1 = postSpaceFilter('address1');
            $address2 = postSpaceFilter('address2');
            $country = postSpaceFilter('country');
            $city = postSpaceFilter('city');
            $state = postSpaceFilter('state');
            $zipcode = postSpaceFilter('zipcode');
            $curSegmentation = postSpaceFilter('curSegmentation');
            $tag = postSpaceFilter('tag');
            $personIncharges = postSpaceFilter('personIncharges');

            $sqlCusFirstName = mysqli_real_escape_string($connect, trim((string) $cusFirstName));
            $sqlCusLastName = mysqli_real_escape_string($connect, trim((string) $cusLastName));
            $sqlCusGender = mysqli_real_escape_string($connect, trim((string) $cusGender));
            $sqlCusEmail = mysqli_real_escape_string($connect, trim((string) $cusEmail));
            $sqlCusBirthday = mysqli_real_escape_string($connect, trim((string) $cusBirthday));
            $sqlCusBirthdayYear = mysqli_real_escape_string($connect, trim((string) $cusBirthdayYear));
            $sqlCusBirthdayMonth = mysqli_real_escape_string($connect, trim((string) $cusBirthdayMonth));
            $sqlCusBirthdayDay = mysqli_real_escape_string($connect, trim((string) $cusBirthdayDay));
            $sqlCusPhoneCode = mysqli_real_escape_string($connect, trim((string) $cusPhoneCode));
            $sqlCusPhoneNum = mysqli_real_escape_string($connect, trim((string) $cusPhoneNum));
            $sqlShippingFirstName = mysqli_real_escape_string($connect, trim((string) $shippingFirstName));
            $sqlShippingLastName = mysqli_real_escape_string($connect, trim((string) $shippingLastName));
            $sqlShippingContactNum = mysqli_real_escape_string($connect, trim((string) $shippingContactNum));
            $sqlCompany = mysqli_real_escape_string($connect, trim((string) $company));
            $sqlAddress1 = mysqli_real_escape_string($connect, trim((string) $address1));
            $sqlAddress2 = mysqli_real_escape_string($connect, trim((string) $address2));
            $sqlCountry = mysqli_real_escape_string($connect, trim((string) $country));
            $sqlCity = mysqli_real_escape_string($connect, trim((string) $city));
            $sqlState = mysqli_real_escape_string($connect, trim((string) $state));
            $sqlZipcode = mysqli_real_escape_string($connect, trim((string) $zipcode));
            $sqlCurSegmentation = mysqli_real_escape_string($connect, trim((string) $curSegmentation));
            $sqlTag = mysqli_real_escape_string($connect, trim((string) $tag));
            $sqlPersonIncharges = mysqli_real_escape_string($connect, trim((string) $personIncharges));

            $variables = [
                'name' => $cusFirstName,
                'last_name' => $cusLastName,
                'gender' => $cusGender,
                'email' => $cusEmail,
                'birthday' => $cusBirthday,
                'birthday_year' => $cusBirthdayYear,
                'birthday_month' => $cusBirthdayMonth,
                'birthday_day' => $cusBirthdayDay,
                'phone_country' => $cusPhoneCode,
                'phone_number' => $cusPhoneNum,
                'shipping_name' => $shippingFirstName,
                'shipping_last_name' => $shippingLastName,
                'shipping_contact_number' => $shippingContactNum,
                'shipping_company' => $company,
                'shipping_address_1' => $address1,
                'shipping_address_2' => $address2,
                'shipping_country_region' => $country,
                'shipping_city' => $city,
                'shipping_state_province' => $state,
                'shipping_zip_code' => $zipcode,
                'default_segmentation' => $curSegmentation,
                'tags' => $tag,
                'person_in_charges' => $personIncharges
            ];

            $datafield = $oldvalarr = $chgvalarr = $newvalarr = array();

            if (trim((string) $cusPhoneCode) === '') {
                $phone_code_err = 'Phone Code is required!';
                break;
            }

            if (isDuplicateRecord("name", $cusFirstName, $tblName, $connect, $dataId) && isDuplicateRecord("last_name", $cusLastName, $tblName, $connect, $dataId) && isDuplicateRecord("email", $cusEmail, $tblName, $connect, $dataId)) {
                $err = "Duplicate record found for " . $pageTitle;
                break;
            }

            if (isDuplicateRecord("name", $cusFirstName, $tblName, $connect, $dataId) && isDuplicateRecord("last_name", $cusLastName, $tblName, $connect, $dataId) && isDuplicateRecord("phone_number", $cusPhoneNum, $tblName, $connect, $dataId)) {
                $err = "Duplicate record found for " . $pageTitle;
                break;
            }

            if (isDuplicateRecord("name", $cusFirstName, $tblName, $connect, $dataId) && isDuplicateRecord("last_name", $cusLastName, $tblName, $connect, $dataId) && isDuplicateRecord("email", $cusEmail, $tblName, $connect, $dataId) && isDuplicateRecord("phone_number", $cusPhoneNum, $tblName, $connect, $dataId)) {
                $err = "Duplicate record found for " . $pageTitle;
                break;
            }

            if ($action == 'addData') {
                try {
                    $_SESSION['tempValConfirmBox'] = true;

                    foreach ($variables as $variable => $value) {
                        if ($value) {
                            array_push($newvalarr, $value);
                            array_push($datafield, $variable);
                        }
                    }

                    $query = "INSERT INTO " . $tblName . "(name,last_name,gender,email,birthday,birthday_year,birthday_month,birthday_day,phone_country,phone_number,shipping_name,shipping_last_name,shipping_contact_number,shipping_company,shipping_address_1,shipping_address_2,shipping_country_region,shipping_city,shipping_state_province,shipping_zip_code,default_segmentation,tags,person_in_charges,create_by,create_date,create_time) VALUES ('$sqlCusFirstName','$sqlCusLastName','$sqlCusGender','$sqlCusEmail','$sqlCusBirthday','$sqlCusBirthdayYear','$sqlCusBirthdayMonth','$sqlCusBirthdayDay','$sqlCusPhoneCode','$sqlCusPhoneNum','$sqlShippingFirstName','$sqlShippingLastName','$sqlShippingContactNum','$sqlCompany','$sqlAddress1','$sqlAddress2','$sqlCountry','$sqlCity','$sqlState','$sqlZipcode','$sqlCurSegmentation','$sqlTag','$sqlPersonIncharges','" . USER_ID . "',curdate(),curtime())";
                 
                    $returnData = mysqli_query($connect, $query);
                    $dataId = $connect->insert_id;
                } catch (Exception $e) {
                    $errorMsg = $e->getMessage();
                    $act = "F";
                }
            } else {
                try {
                    foreach ($variables as $variable => $value) {
                        if ($row[$variable] != $value) {
                            array_push($oldvalarr, $row[$variable]);
                            array_push($chgvalarr, $value);
                            array_push($datafield, $variable);
                        }
                    }

                    $_SESSION['tempValConfirmBox'] = true;

                    if ($oldvalarr && $chgvalarr) {
                        $query = "UPDATE $tblName SET name = '$sqlCusFirstName', last_name = '$sqlCusLastName', gender = '$sqlCusGender', email = '$sqlCusEmail', birthday = '$sqlCusBirthday', birthday_year = '$sqlCusBirthdayYear', birthday_month = '$sqlCusBirthdayMonth', birthday_day = '$sqlCusBirthdayDay', phone_country = '$sqlCusPhoneCode', phone_number = '$sqlCusPhoneNum', shipping_name = '$sqlShippingFirstName', shipping_last_name = '$sqlShippingLastName', shipping_contact_number = '$sqlShippingContactNum', shipping_company = '$sqlCompany', shipping_address_1 = '$sqlAddress1', shipping_address_2 = '$sqlAddress2', shipping_country_region = '$sqlCountry', shipping_city = '$sqlCity', shipping_state_province = '$sqlState', shipping_zip_code = '$sqlZipcode', default_segmentation = '$sqlCurSegmentation', tags = '$sqlTag', person_in_charges = '$sqlPersonIncharges', update_date = CURDATE(), update_time = CURTIME(), update_by = '" . USER_ID . "' WHERE id = '$dataId'";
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
                    'log_act'      => $pageAction,
                    'cdate'        => $cdate,
                    'ctime'        => $ctime,
                    'uid'          => USER_ID,
                    'cby'          => USER_ID,
                    'query_rec'    => $query,
                    'query_table'  => $tblName,
                    'page'         => $pageTitle,
                    'connect'      => $connect,
                ];

                if ($pageAction == 'Add') {
                    $log['newval'] = implodeWithComma($newvalarr);
                    $log['act_msg'] = actMsgLog($dataId, $datafield, $newvalarr, '', '', $tblName, $pageAction, (isset($returnData) ? '' : $errorMsg));
                } else if ($pageAction == 'Edit') {
                    $log['oldval']  = implodeWithComma($oldvalarr);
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

//Function(title, subtitle, page name, ajax url path, redirect path, action)
//To show action dialog after finish certain action (eg. edit)

if (isset($_SESSION['tempValConfirmBox'])) {
    unset($_SESSION['tempValConfirmBox']);
    echo $clearLocalStorage;
    echo '<script>confirmationDialog("","","' . $pageTitle . '","","' . $redirectPage . '","' . $act . '");</script>';
}

?>

<!DOCTYPE html>
<html>

<head>
    <link rel="stylesheet" href="<?= $SITEURL ?>/css/main.css">
</head>

<body>
    

    <div class="page-load-cover">
        <div class="d-flex flex-column my-3 ms-3">
            <p><a href="<?= $redirectPage ?>"><?= $pageTitle ?></a> <i class="fa-solid fa-chevron-right fa-xs"></i>
                <?php echo $pageActionTitle ?>
            </p>
        </div>

        <div id="formContainer" class="container d-flex justify-content-center">
            <div class="col-8 col-md-6 formWidthAdjust">
                <form id="myForm" method="post" novalidate>
                    <div class="form-group mb-5">
                        <h2>
                            <?php echo $pageActionTitle ?>
                        </h2>
                    </div>

                    <div id="err_msg" class="text-center h5">
                        <span class="mt-n1"><?php if (isset($err)) echo $err; ?></span>
                    </div>

                    <div class="step" id="personalInfo">

                        <fieldset class="border p-2" style="border-radius: 3px;">
                            <legend class="float-none w-auto p-2">Basic information</legend>
                            <div class="form-group mb-3">
                                <div class="row">
                                    <div class="col-sm-6">
                                        <label class="form-label" for="cusFirstName">First Name <span
                                        class="requireRed">*</span></label>
                                        <input class="form-control " type="text" name="cusFirstName" id="cusFirstName" value="<?php if (isset($row['name'])) echo $row['name'] ?>" required <?php if ($act == '') echo 'readonly' ?>>
                                    </div>

                                    <div class="col-sm-6">
                                        <label class="form-label" for="cusLastName">Last Name</label>
                                        <input class="form-control " type="text" name="cusLastName" id="cusLastName" value="<?php if (isset($row['last_name'])) echo $row['last_name'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>
                                </div>
                            </div>


                            <div class="form-group mb-3">
                                <div class="row">

                                    <div class="col-sm-3">
                                        <label class="form-label" for="cusGender">Gender <span
                                        class="requireRed">*</span></label>
                                        <select class="form-select" aria-label="Default select example" name="cusGender" id="cusGender" required <?php if ($act == '') echo 'disabled' ?>>
                                            <option value="" disabled selected>Select customer gender</option>
                                            <option value="Female" <?php echo isset($row['gender']) && $row['gender'] == 'Female' ? "selected" : ""; ?>>Female</option>
                                            <option value="Male" <?php echo isset($row['gender']) && $row['gender'] == 'Male' ? "selected" : ""; ?>>Male</option>
                                        </select>
                                    </div>

                                    <div class="col-sm-5">
                                        <label class="form-label" for="cusEmail">Email <span
                                        class="requireRed">*</span></label>
                                        <input class="form-control " type="email" name="cusEmail" id="cusEmail" value="<?php if (isset($row['email'])) echo $row['email'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                        <span id="emailMsg"></span>
                                    </div>

                                    <div class="col-sm-4">
                                        <label class="form-label" for="cusBirthdayDay">Birthday <span class="requireRed">*</span></label>
                                        <?php
                                        $bdYearValue = isset($row['birthday_year']) ? trim((string) $row['birthday_year']) : '';
                                        $bdMonthValue = isset($row['birthday_month']) ? trim((string) $row['birthday_month']) : '';
                                        $bdDayValue = isset($row['birthday_day']) ? trim((string) $row['birthday_day']) : '';
                                        if ($bdYearValue === '' && $bdMonthValue === '' && $bdDayValue === '' && !empty($row['birthday']) && substr((string) $row['birthday'], 0, 4) !== '0000') {
                                            $bdParts = explode('-', (string) $row['birthday']);
                                            if (count($bdParts) === 3) {
                                                $bdYearValue = (string) (int) $bdParts[0];
                                                $bdMonthValue = (string) (int) $bdParts[1];
                                                $bdDayValue = (string) (int) $bdParts[2];
                                            }
                                        }
                                        ?>
                                        <div class="d-flex gap-2">
                                            <select class="form-select" name="cusBirthdayDay" id="cusBirthdayDay" required <?php if ($act == '') echo 'disabled' ?>>
                                                <option value="">Day</option>
                                                <?php for ($d = 1; $d <= 31; $d++) { ?>
                                                    <option value="<?= $d ?>" <?= ((string) $d === $bdDayValue) ? 'selected' : '' ?>><?= $d ?></option>
                                                <?php } ?>
                                            </select>
                                            <select class="form-select" name="cusBirthdayMonth" id="cusBirthdayMonth" required <?php if ($act == '') echo 'disabled' ?>>
                                                <option value="">Month</option>
                                                <?php for ($m = 1; $m <= 12; $m++) { ?>
                                                    <option value="<?= $m ?>" <?= ((string) $m === $bdMonthValue) ? 'selected' : '' ?>><?= $m ?></option>
                                                <?php } ?>
                                            </select>
                                            <select class="form-select" name="cusBirthdayYear" id="cusBirthdayYear" required <?php if ($act == '') echo 'disabled' ?>>
                                                <option value="">Year</option>
                                                <?php for ($y = (int) date('Y'); $y >= 1900; $y--) { ?>
                                                    <option value="<?= $y ?>" <?= ((string) $y === $bdYearValue) ? 'selected' : '' ?>><?= $y ?></option>
                                                <?php } ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>


                            <div class="form-group mb-3">
                                <div class="row">

                                    <div class="col-sm-3 autocomplete">
                                        <label class="form-label form_lbl" id='cusPhoneCode_lbl'for="cusPhoneCode">Phone Code<span
                                        class="requireRed">*</span></label>
                                        <?php
                                        $phone_code_val = '';
                                        if (!empty($row['phone_country'])) {
                                            $resultPhoneCode = getData('phonecode', "id='" . $row['phone_country'] . "'", '', COUNTRIES, $connect);
                                            if ($resultPhoneCode && $resultPhoneCode->num_rows > 0) {
                                                $phone_code_val = $resultPhoneCode->fetch_assoc()['phonecode'];
                                            } else {
                                                $phone_code_val = $row['phone_country']; // Fallback
                                            }
                                        }
                                        if (post('actionBtn') && post('actionBtn') !== 'back') {
                                            $phone_code_val = postSpaceFilter('cusPhoneCode');
                                        }
                                        ?>
                                        <input class="form-control" type="text" name="cusPhoneCode" id="cusPhoneCode" <?php if ($act == '') echo 'disabled' ?> placeholder="<?php echo ($act != '') ? '+' : '' ?>" value="<?php echo htmlspecialchars($phone_code_val, ENT_QUOTES, 'UTF-8'); ?>">
                                        <span id="phoneCodeMsg"><?php if (isset($phone_code_err)) { ?><p style='color:red;margin-bottom:0'><?php echo $phone_code_err; ?></p><?php } ?></span>

                                
                                            
                                    </div>

                                    <div class="col-sm-9">
                                        <label class="form-label" for="cusPhoneNum">Phone Number <span
                                        class="requireRed">*</span></label>
                                        <input type="text" name="cusPhoneNum" id="cusPhoneNum" class="form-control" style="height: 40px;" required value="<?php if (isset($row['phone_number'])) echo $row['phone_number'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        <fieldset class="border p-2" style="border-radius: 3px;">
                            <legend class="float-none w-auto p-2">Shipping Info</legend>

                            <div class="form-group mb-3">
                                <div class="row">
                                    <div class="col-sm-6">
                                        <label class="form-label" for="shippingFirstName">First Name </label>
                                        <input class="form-control " type="text" name="shippingFirstName" id="shippingFirstName" value="<?php if (isset($row['shipping_name'])) echo $row['shipping_name'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>

                                    <div class="col-sm-6">
                                        <label class="form-label" for="shippingLastName">Last Name</label>
                                        <input class="form-control " type="text" name="shippingLastName" id="shippingLastName" value="<?php if (isset($row['shipping_last_name'])) echo $row['shipping_last_name'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-3">
                                <div class="row">
                                    <div class="col-sm-6">
                                        <label class="form-label" for="shippingContactNum">Contact Number</label>
                                        <input class="form-control " type="text" name="shippingContactNum" id="shippingContactNum" value="<?php if (isset($row['shipping_contact_number'])) echo $row['shipping_contact_number'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>

                                    <div class="col-sm-6">
                                        <label class="form-label" for="company">Company</label>
                                        <input class="form-control " type="text" name="company" id="company" value="<?php if (isset($row['shipping_company'])) echo $row['shipping_company'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group mb-3">
                                <div class="row">
                                    <div class="col-sm-6">
                                        <label class="form-label" for="address1">Address Line 1</label>
                                        <input class="form-control " type="text" name="address1" id="address1" value="<?php if (isset($row['shipping_address_1'])) echo $row['shipping_address_1'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>


                                    <div class="col-sm-6">
                                        <label class="form-label" for="address2">Address Line 2</label>
                                        <input class="form-control " type="text" name="address2" id="address2" value="<?php if (isset($row['shipping_address_2'])) echo $row['shipping_address_2'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>
                                </div>
                            </div>


                            <div class="form-group mb-3">
                                <div class="row">
                                    <div class="col-sm-3 autocomplete">
                                        <label class="form-label" for="country">Country/Region</label>
                                        <?php
                                        $country_name = '';
                                        $country_val = isset($row['shipping_country_region']) ? $row['shipping_country_region'] : (isset($row['country']) ? $row['country'] : '');
                                        
                                        if (!empty($country_val)) {
                                            $country_rst = getData('nicename', "id='" . $country_val . "'", '', COUNTRIES, $connect);
                                            if ($country_rst && $country_rst->num_rows > 0) {
                                                $country_name = $country_rst->fetch_assoc()['nicename'];
                                            } else {
                                                $country_name = $country_val;
                                            }
                                        }
                                        ?>
                                        <input class="form-control" type="text" name="country" id="country" <?php if ($act == '') echo 'disabled' ?> value="<?php echo $country_name; ?>">
                                        <input type="hidden" name="country_hidden" id="country_hidden" value="<?php echo $country_val; ?>">
                                            <?php if (isset($country_err)) { ?>
                                                <div id="err_msg">
                                                    <span class="mt-n1"><?php echo $country_err; ?></span>
                                                </div>
                                            <?php } ?>
                                    </div>

                                    <div class="col-sm-3">
                                        <label class="form-label" for="city">City</label>
                                        <input class="form-control " type="text" name="city" id="city" value="<?php if (isset($row['shipping_city'])) echo $row['shipping_city'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>

                                    <div class="col-sm-3">
                                        <label class="form-label" for="state">State/province</label>
                                        <input class="form-control " type="text" name="state" id="state" value="<?php if (isset($row['shipping_state_province'])) echo $row['shipping_state_province'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>

                                    <div class="col-sm-3">
                                        <label class="form-label" for="zipcode">ZIP Code</label>
                                        <input class="form-control " type="number" name="zipcode" id="zipcode" value="<?php if (isset($row['shipping_zip_code'])) echo $row['shipping_zip_code'] ?>" <?php if ($act == '') echo 'readonly' ?>>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        <fieldset class="border p-2" style="border-radius: 3px;">
                            <legend class="float-none w-auto p-2">Other </legend>
                            <div class="form-group mb-3">

                                <div class="row">
                                    <div class="col-sm-4">
                                        <label class="form-label" for="curSegmentation">Customer Segmentation </label>
                                        <select class="form-select" aria-label="Default select example" name="curSegmentation" id="curSegmentation" <?php if ($act == '') echo 'disabled' ?>>
                                            <?php
                                            $resultCusSegmentation = getData('*', '', '', CUR_SEGMENTATION, $connect);

                                            echo "<option value='' disabled selected>Select customer sgementation</option>";

                                            if (!$resultCusSegmentation) {
                                                echo "<option value='' disabled>Unavailable now (please try later)</option>";
                                            } else {
                                                while ($rowCurSegmentation = $resultCusSegmentation->fetch_assoc()) {
                                                    $selected = isset($row['default_segmentation']) && $rowCurSegmentation['id'] == $row['default_segmentation'] ? "selected" : "";
                                                    echo "<option value='{$rowCurSegmentation['id']}' $selected>{$rowCurSegmentation['name']}</option>";
                                                }
                                            }
                                            ?>
                                        </select>
                                    </div>

                                    <div class="col-sm-4">
                                        <label class="form-label" for="tag">Tags </label>
                                        <select class="form-select" aria-label="Default select example" name="tag" id="tag" <?php if ($act == '') echo 'disabled' ?>>
                                            <?php
                                            $resultTag = getData('*', '', '', TAG, $connect);

                                            echo "<option value='' disabled selected>Select customer tags</option>";

                                            if (!$resultTag) {
                                                echo "<option value='' disabled>Unavailable now (please try later)</option>";
                                            } else {
                                                while ($rowTag = $resultTag->fetch_assoc()) {
                                                    $selected = isset($row['tags']) && $rowTag['id'] == $row['tags'] ? "selected" : "";
                                                    echo "<option value='{$rowTag['id']}' $selected>{$rowTag['name']}</option>";
                                                }
                                            }
                                            ?>
                                        </select>
                                    </div>

                                    <div class="col-sm-4 autocomplete">
                                        <label class="form-label" for="personIncharges">Person in charges </label>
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
                                            <input class="form-control" type="text" name="personIncharges" id="personIncharges" <?php if ($act == '') echo 'disabled' ?> value="<?php echo $defaultUser ?>">
                                            <input type="hidden" name="personIncharges_hidden" id="personIncharges_hidden" value="<?php echo $loggedInUserId ?>">
                                            <?php } ?>
                                            <?php
                                        if (($act == 'E' || $act == '')) {
                                            $pic_name = '';
                                            $pic_val = isset($row['person_in_charges']) ? $row['person_in_charges'] : '';
                                            
                                            if (!empty($pic_val)) {
                                                $pic_rst = getData('name', "id='" . $pic_val . "'", '', USR_USER, $connect);
                                                if ($pic_rst && $pic_rst->num_rows > 0) {
                                                    $pic_name = $pic_rst->fetch_assoc()['name'];
                                                } else {
                                                    $pic_name = $pic_val;
                                                }
                                            }
                                            ?>
                                            <input class="form-control" type="text" name="personIncharges" id="personIncharges" <?php if ($act == '') echo 'disabled' ?> value="<?php echo $pic_name; ?>">
                                            <input type="hidden" name="personIncharges_hidden" id="personIncharges_hidden" value="<?php echo $pic_val; ?>">
                                        <?php } ?>
                                        <?php if (isset($pic_err)) { ?>
                                            <div id="err_msg">
                                                <span class="mt-n1">
                                                    <?php echo $pic_err; ?>
                                                </span>
                                            </div>
                                        <?php } ?>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                    </div>
                </form>

                    <?php
                    if ($dataId) {
                        $customerLabel = '';
                        if (isset($row['name']) && trim((string) $row['name']) !== '') {
                            $customerLabel = trim((string) $row['name']);
                            if (isset($row['last_name']) && trim((string) $row['last_name']) !== '') {
                                $customerLabel .= ' ' . trim((string) $row['last_name']);
                            }
                        }

                        $customerLogReturnUrl = $SITEURL . '/customer/customerInfo.php?id=' . (int) $dataId;
                        if ($act !== '') {
                            $customerLogReturnUrl .= '&act=' . urlencode((string) $act);
                        }

                        $customerLogContext = urlResolveUserRecordLogContext($connect, $connect, array(
                            'customer_id' => (int) $dataId,
                            'customer_column' => 'cust_id',
                            'customer_label' => $customerLabel,
                            'return_url' => $customerLogReturnUrl,
                            'ajax_url' => $SITEURL . '/users/user_record_log.php',
                            'customer_only' => true,
                            'customer_lookup_connect' => $connect,
                        ));

                        // Kept on the page until the timeline has been checked against live
                        // data, but hidden: it renders nothing the reader can reach, and its
                        // own save handlers only fire on a form submit that cannot happen here.
                        echo '<div class="customer-original-log" hidden aria-hidden="true">';
                        urlRenderUserRecordLogModule($connect, $connect, array(
                            'table_name' => USER_RECORD_LOG,
                            'context' => $customerLogContext,
                            'section_heading' => 'User Record Log',
                            'show_scope_note' => true,
                            'approval_panel_html' => isset($customerInfoUserRecordLogApproval['panel_html']) ? $customerInfoUserRecordLogApproval['panel_html'] : '',
                            'approval_record_id' => isset($customerInfoUserRecordLogApproval['approval_record_id']) ? $customerInfoUserRecordLogApproval['approval_record_id'] : 0,
                            'approval_request_id' => isset($customerInfoUserRecordLogApproval['approval_request_id']) ? $customerInfoUserRecordLogApproval['approval_request_id'] : 0,
                            'approval_action_url' => isset($customerInfoUserRecordLogApproval['action_url']) ? $customerInfoUserRecordLogApproval['action_url'] : '',
                        ));
                        echo '</div>';
                    }
                    if ($dataId && isset($row['id']) && isActionAllowed($pageAction, $pinAccess)) {
                        customerTimelineRenderCustomerInfoPreview($connect, (int) $dataId, $canManageCustomerRecords);
                    }
                    ?>

                <?php echo commonRenderCreateUpdateInfo(isset($row) ? $row : array(), $connect, isset($act) ? $act : ''); ?>
                <div class="form-group mt-5 d-flex justify-content-center flex-md-row flex-column">
                    <?php echo ($act) ? '<button class="btn btn-rounded btn-primary mx-2 mb-2" form="myForm" name="actionBtn" value="' . $actionBtnValue . '">' . $pageActionTitle . '</button>' : ''; ?>
                    <button class="btn btn-rounded btn-primary mx-2 mb-2 backBtn" form="myForm" name="actionBtn" value="back">Back</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        //Initial Page And Action Value
        const page = "<?= $pageTitle ?>";
        const action = "<?php echo isset($act) ? $act : ''; ?>";

        checkCurrentPage(page, action);
        setButtonColor();
        preloader(300, action);

        $(document).ready(function() {
            document.getElementById('cusPhoneCode').addEventListener('input', function() {
                if (!(/^\+/.test(this.value))) {
                    this.value = '+' + this.value;
                }
                });
            if (!($("#personIncharges").attr('disabled'))) { 
                $("#personIncharges").keyup(function() { 
                    var param = { 
                        search: $(this).val(), 
                        searchType: 'name', // column of the table
                        elementID: $(this).attr('id'), // id of the input
                        hiddenElementID: $(this).attr('id') + '_hidden', // hidden input for storing the value
                        dbTable: '<?= USR_USER ?>', // json filename (generated when login)
                    }
                    searchInput(param, '<?= $SITEURL ?>');  console.log(searchInput);
                });
                
            
            }
            if (!($("#country").attr('disabled'))) {
                $("#country").keyup(function() {
                    var param = {
                        search: $(this).val(),
                        searchType: 'nicename', // column of the table
                        elementID: $(this).attr('id'), // id of the input
                        hiddenElementID: $(this).attr('id') + '_hidden', // hidden input for storing the value
                        dbTable: '<?= COUNTRIES ?>', // json filename (generated when login)
                    }
                    searchInput(param, '<?= $SITEURL ?>');
                });
            }
            if (!($("#cusPhoneCode").attr('disabled'))) {
                    $("#cusPhoneCode").keyup(function() {
                        var searchValue = $(this).val().replace(/^\+/, ''); // Remove leading plus sign
                        var param = {
                            search: searchValue,
                            searchType: 'phonecode', // column of the table
                            elementID: $(this).attr('id'), // id of the input
                            hiddenElementID: $(this).attr('id') + '_hidden', // hidden input for storing the value
                            dbTable: '<?= COUNTRIES ?>', // json filename (generated when login)
                        }
                        searchInput(param, '<?= $SITEURL ?>');
                    });
                }

            function validateEmail() {
            // get value of input email
            var email = $("#cusEmail").val();
            // use reular expression
            var reg = /^\w+([-+.']\w+)*@\w+([-.]\w+)*\.\w+([-.]\w+)*$/
            if (reg.test(email)) {
                return true;
            } else {
                return false;
            }
        }

            function validatePhoneCode() {
                var phoneCodeRaw = $("#cusPhoneCode").val() || "";
                var phoneCodeDigits = phoneCodeRaw.replace(/\+/g, '').trim();
                if (phoneCodeDigits === '') {
                    $("#phoneCodeMsg").html("<p style='color:red;margin-bottom:0'>Phone Code is required!</p>");
                    return false;
                }
                $("#phoneCodeMsg").html("");
                return true;
            }

            $(document).on("click", "button[name='actionBtn']", function(event) {
                if ($(this).val() === "back") {
                    return true;
                }

                if (!validatePhoneCode()) {
                    event.preventDefault();
                }

                if (!validateEmail()) {
                    $("#emailMsg").html("<p style='color:red;margin-bottom:0'>Invalid Email Format</p>");
                    event.preventDefault();
                }

                if (!$("#cusEmail").val()) {
                    $("#emailMsg").html("<p style='color:red;margin-bottom:0'>Email is required!</p>");
                    event.preventDefault();
                }
            });
        });

        $(document).on("click", "button[name='actionBtn']", function() {
            var btnValue = $(this).val();
    
            if (btnValue === "back") {
                return true;
            }
    
            var email = $("#cusEmail").val();  
            if (email.trim() === "") {
                 return true;
                }

                var reg = /^\w+([-+.']\w+)*@\w+([-.]\w+)*\.\w+([-.]\w+)*$/;
                if (reg.test(email)) {
                    return true;
                } else {
                    $("#emailMsg").text("Invalid email format").css("color", "red");
                    return false;
                }
            });

    </script>

</body>

</html>
