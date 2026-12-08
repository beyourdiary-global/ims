<?php

if (defined('ROOT') && is_file(ROOT . '/include/customer_follow_up_common.php')) {
    include_once ROOT . '/include/customer_follow_up_common.php';
}

if (!function_exists('customerTimelinePreviewEscape')) {
    function customerTimelinePreviewEscape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('customerTimelinePreviewGetCustomerColumn')) {
    function customerTimelinePreviewGetCustomerColumn($platform)
    {
        $platform = strtolower(trim((string) $platform));
        $customerColumns = array(
            'customer_info' => 'cust_id',
            'shopee' => 'shopee_cust_id',
            'lazada' => 'lazada_cust_id',
            'facebook' => 'facebook_cust_id',
            'website' => 'website_cust_id',
        );
        return isset($customerColumns[$platform]) ? $customerColumns[$platform] : '';
    }
}

if (!function_exists('customerTimelinePreviewTableExists')) {
    function customerTimelinePreviewTableExists($connect, $tableName)
    {
        static $cache = array();
        $tableName = preg_replace('/[^A-Za-z0-9_]/', '', (string) $tableName);
        if (!($connect instanceof mysqli) || $tableName === '') {
            return false;
        }

        $cacheKey = spl_object_hash($connect) . '|' . $tableName;
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        $cache[$cacheKey] = false;
        $result = mysqli_query($connect, 'SHOW TABLES');
        if ($result) {
            while ($row = mysqli_fetch_row($result)) {
                if (isset($row[0]) && (string) $row[0] === $tableName) {
                    $cache[$cacheKey] = true;
                    break;
                }
            }
        }

        return $cache[$cacheKey];
    }
}

if (!function_exists('customerTimelinePreviewActionTitle')) {
    function customerTimelinePreviewActionTitle($actionType)
    {
        $labels = array(
            'submit_follow_up' => 'Follow-up submitted',
            'resubmit_rejected_follow_up' => 'Follow-up resubmitted',
            'approve_follow_up' => 'Follow-up approved',
            'reject_follow_up' => 'Follow-up rejected',
            'complete_follow_up' => 'Follow-up completed',
            'request_postponement' => 'Postponement requested',
            'approve_postponement' => 'Postponement approved',
            'reject_postponement' => 'Postponement rejected',
            'schedule_next_follow_up_from_customer_page' => 'Next follow-up scheduled',
            'overwrite_follow_up_date' => 'Follow-up date changed',
            'adjust_follow_up_round' => 'Follow-up round changed',
            'contact_number_edited' => 'Contact number edited',
            'merged_duplicate_case' => 'Duplicate case merged',
            'assign_tag_follow_up_appeal' => 'Customer tag added',
            'create_tag_follow_up_appeal' => 'Customer tag created',
            'request_cancel_follow_up' => 'Cancellation requested',
            'approve_cancel_follow_up' => 'Cancellation approved',
            'reject_cancel_follow_up' => 'Cancellation rejected',
            'submit_missing_next_follow_up_date' => 'Follow-up date added',
            'reschedule_follow_up_date' => 'Follow-up date rescheduled',
            'allow_auto_follow_up' => 'Auto follow-up enabled',
            'mark_missed_follow_up' => 'Round marked missed',
            'due_follow_up_notice' => 'Follow-up due notice',
        );
        $actionType = trim((string) $actionType);
        if (isset($labels[$actionType])) {
            return $labels[$actionType];
        }

        // Never show a raw machine key to the reader; an unknown action still needs to look
        // like a sentence rather than "assign_tag_follow_up_appeal".
        return $actionType !== ''
            ? ucfirst(trim(str_replace(array('_', '  '), array(' ', ' '), $actionType)))
            : 'Follow-up action';
    }
}

if (!function_exists('customerTimelinePreviewGetAttachments')) {
    function customerTimelinePreviewGetAttachments($row)
    {
        if (!is_array($row)) {
            return array();
        }
        if (function_exists('urlDecodeUserRecordLogAttachmentSequence')) {
            return urlDecodeUserRecordLogAttachmentSequence(
                isset($row['attachment']) ? $row['attachment'] : '',
                isset($row['attachment_sequence']) ? $row['attachment_sequence'] : ''
            );
        }
        return array();
    }
}

if (!function_exists('customerTimelinePreviewRenderAttachmentLinks')) {
    function customerTimelinePreviewRenderAttachmentLinks($attachments)
    {
        if (!is_array($attachments) || empty($attachments) || !function_exists('urlBuildUserRecordLogAttachmentUrl')) {
            return '';
        }

        $items = array();
        foreach ($attachments as $attachment) {
            $attachment = trim(str_replace('\\', '/', (string) $attachment));
            if ($attachment === '') {
                continue;
            }
            $url = urlBuildUserRecordLogAttachmentUrl(
                $attachment,
                function_exists('urlGetUserRecordLogUploadWebDir') ? urlGetUserRecordLogUploadWebDir() : ''
            );
            if ($url === '') {
                continue;
            }
            $fileName = basename($attachment);
            $safeUrl = customerTimelinePreviewEscape($url);
            $safeName = customerTimelinePreviewEscape($fileName !== '' ? $fileName : 'Open file');
            $extension = strtolower(pathinfo($attachment, PATHINFO_EXTENSION));
            if (in_array($extension, array('jpg', 'jpeg', 'png', 'webp', 'gif'), true)) {
                $items[$attachment] = '<button type="button" class="ct-proof-image" data-ct-image="' . $safeUrl . '" data-ct-image-name="' . $safeName . '" aria-label="Enlarge proof: ' . $safeName . '">'
                    . '<img src="' . $safeUrl . '" alt="Proof thumbnail: ' . $safeName . '" loading="lazy"><span>' . $safeName . '</span></button>';
            } else {
                $items[$attachment] = '<a class="ct-proof-link" href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer">'
                    . $safeName . ' · Open file</a>';
            }
        }

        if (empty($items)) {
            return '';
        }
        return '<div class="ct-proof"><span class="ct-proof-label">Proof</span><div class="ct-proof-links">' . implode('', $items) . '</div></div>';
    }
}

if (!function_exists('customerTimelinePreviewRenderFollowUpAttachment')) {
    function customerTimelinePreviewRenderFollowUpAttachment($attachmentPath)
    {
        $attachmentPath = trim(str_replace('\\', '/', (string) $attachmentPath));
        if ($attachmentPath === '' || !function_exists('customerFollowUpBuildAttachmentUrl')) {
            return '';
        }
        $url = customerFollowUpBuildAttachmentUrl($attachmentPath);
        if ($url === '') {
            return '';
        }
        $fileName = basename($attachmentPath);
        $safeUrl = customerTimelinePreviewEscape($url);
        $safeName = customerTimelinePreviewEscape($fileName !== '' ? $fileName : 'Follow-Up proof');
        $extension = strtolower(pathinfo($attachmentPath, PATHINFO_EXTENSION));
        if (in_array($extension, array('jpg', 'jpeg', 'png', 'webp', 'gif'), true)) {
            return '<div class="ct-proof"><span class="ct-proof-label">Submitted proof</span><div class="ct-proof-links">'
                . '<button type="button" class="ct-proof-image" data-ct-image="' . $safeUrl . '" data-ct-image-name="' . $safeName . '" aria-label="Enlarge proof: ' . $safeName . '">'
                . '<img src="' . $safeUrl . '" alt="Follow-Up proof thumbnail: ' . $safeName . '" loading="lazy"><span>' . $safeName . '</span></button></div></div>';
        }
        return '<div class="ct-proof"><span class="ct-proof-label">Submitted proof</span><div class="ct-proof-links"><a class="ct-proof-link" href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer">' . $safeName . ' · Open file</a></div></div>';
    }
}

if (!function_exists('customerTimelinePreviewRenderLightboxMarkup')) {
    function customerTimelinePreviewRenderLightboxMarkup()
    {
        return '<div class="ct-lightbox" hidden role="dialog" aria-modal="true" aria-label="Proof image preview">'
            . '<div class="ct-lightbox-panel"><button type="button" class="ct-lightbox-close" aria-label="Close image preview">×</button>'
            . '<img src="" alt=""><div class="ct-lightbox-caption"></div></div></div>'
            . '<script>(function(){if(window.__customerTimelineLightboxBound){return;}window.__customerTimelineLightboxBound=true;var active=null;var previousFocus=null;function close(){if(!active){return;}active.hidden=true;active.querySelector("img").src="";document.body.style.overflow="";if(previousFocus){previousFocus.focus();}active=null;}document.addEventListener("click",function(event){var closeButton=event.target.closest(".ct-lightbox-close");if(closeButton){close();return;}var lightbox=event.target.closest(".ct-lightbox");if(lightbox&&event.target===lightbox){close();return;}var trigger=event.target.closest(".ct-proof-image[data-ct-image]");if(!trigger){return;}var root=trigger.closest(".customer-follow-up-workflow, .customer-timeline-preview");if(!root){return;}active=root.querySelector(".ct-lightbox");if(!active){return;}previousFocus=trigger;var image=active.querySelector("img");var name=trigger.getAttribute("data-ct-image-name")||"Proof image";image.src=trigger.getAttribute("data-ct-image");image.alt=name;active.querySelector(".ct-lightbox-caption").textContent=name;active.hidden=false;document.body.style.overflow="hidden";active.querySelector(".ct-lightbox-close").focus();});document.addEventListener("keydown",function(event){if(event.key==="Escape"){close();}});})();</script>';
    }
}

if (!function_exists('customerTimelinePreviewRenderReviewScript')) {
    /**
     * Approve/Reject posts in place and swaps in the rebuilt queue and timeline, so a reviewer
     * keeps their scroll position and does not lose the page they were working in.
     */
    function customerTimelinePreviewRenderReviewScript()
    {
        return '<script>(function(){'
            . 'if(window.__customerTimelineReviewBound){return;}window.__customerTimelineReviewBound=true;'
            . 'function slots(){return{workflow:document.querySelector("[data-customer-timeline-workflow]"),timeline:document.querySelector("[data-customer-timeline-events]")};}'
            . 'function showInlineError(form,message){var card=form.closest(".fu-review-card");var box=card?card.querySelector("[data-ct-review-feedback]"):null;if(!box){return;}box.className="fu-review-feedback danger";box.textContent=message;box.hidden=false;}'
            . 'function showFlash(type,message){var live=document.querySelector("[data-ct-flash-live]");if(!live){return;}'
            // Drop any server-rendered banner before showing the live one, so the reviewer
            // never reads the same outcome twice.
            . 'var stale=document.querySelectorAll("[data-ct-flash]:not([data-ct-flash-live])");for(var s=0;s<stale.length;s++){stale[s].parentNode&&stale[s].parentNode.removeChild(stale[s]);}'
            . 'live.className="fu-flash"+(type==="danger"?" danger":"");live.textContent=message;live.hidden=false;}'
            . 'document.addEventListener("submit",function(event){'
            . 'var form=event.target;if(!form||!form.matches||!form.matches("form[data-ct-review-form]")){return;}'
            . 'event.preventDefault();'
            . 'var action=form.getAttribute("data-ct-review-action")||"";'
            . 'var reason=form.querySelector("[name=reject_reason]");'
            . 'if(action==="reject"&&reason&&reason.value.trim()===""){showInlineError(form,"Please enter a rejection reason.");reason.focus();return;}'
            . 'var buttons=form.querySelectorAll("button[type=submit]");'
            . 'for(var i=0;i<buttons.length;i++){buttons[i].disabled=true;}'
            . 'form.setAttribute("aria-busy","true");'
            . 'var data=new FormData(form);data.set("customer_timeline_ajax","1");'
            . 'var anchor=document.querySelector("[data-customer-timeline-workflow]");'
            . 'var anchorTop=anchor?anchor.getBoundingClientRect().top:0;'
            . 'fetch(window.location.href,{method:"POST",body:data,headers:{"X-Requested-With":"XMLHttpRequest","Accept":"application/json"},credentials:"same-origin"})'
            . '.then(function(response){return response.text().then(function(text){var payload={};if(text){try{payload=JSON.parse(text);}catch(error){throw new Error("Unexpected response from the server.");}}if(!response.ok&&!payload.message){throw new Error("Unable to complete this action right now.");}return payload;});})'
            . '.then(function(payload){'
            . 'var target=slots();'
            . 'if(payload.workflow_html&&target.workflow){target.workflow.innerHTML=payload.workflow_html;}'
            . 'if(payload.timeline_html&&target.timeline){target.timeline.innerHTML=payload.timeline_html;}'
            // Approving removes a card, so the page gets shorter; keep the reviewer looking at
            // the same place instead of yanking them to the top. This runs a frame later on
            // purpose: the browser applies its own scroll anchoring during layout, and
            // correcting in the same frame would be overwritten by it.
            . 'if(anchor){requestAnimationFrame(function(){var shift=anchor.getBoundingClientRect().top-anchorTop;if(Math.abs(shift)>1){window.scrollBy(0,shift);}});}'
            . 'showFlash(payload.type||(payload.success?"success":"danger"),payload.message||"Action completed.");'
            . '})'
            . '.catch(function(error){for(var i=0;i<buttons.length;i++){buttons[i].disabled=false;}form.removeAttribute("aria-busy");showInlineError(form,error&&error.message?error.message:"Unable to complete this action right now.");});'
            . '});'
            . '})();</script>';
    }
}

if (!function_exists('customerTimelinePreviewRenderMessageSnapshot')) {
    function customerTimelinePreviewRenderMessageSnapshot($payload, $heading = 'Message sent to customer')
    {
        if (!is_array($payload)) {
            $payload = array();
        }
        $messageStatus = strtolower(trim((string) (isset($payload['sent_message_status']) ? $payload['sent_message_status'] : '')));
        $messageText = trim((string) (isset($payload['sent_message_text']) ? $payload['sent_message_text'] : ''));
        $html = '<div class="ct-message-snapshot"><div class="ct-message-snapshot-title">' . customerTimelinePreviewEscape($heading) . '</div>';
        if ($messageStatus === 'not_sent') {
            $html .= '<div class="ct-message-snapshot-empty">No written message was sent for this follow-up.</div>';
        } elseif ($messageText !== '') {
            $html .= '<details class="ct-message-snapshot-details"><summary>View complete message (' . (function_exists('mb_strlen') ? (int) mb_strlen($messageText, 'UTF-8') : strlen($messageText)) . ' characters)</summary>'
                . '<div class="ct-message-snapshot-body">' . nl2br(customerTimelinePreviewEscape($messageText)) . '</div></details>';
        } else {
            $html .= '<div class="ct-message-snapshot-empty">No sent-message snapshot was recorded for this submission.</div>';
        }
        $shortcutText = trim((string) (isset($payload['message_shortcut_text']) ? $payload['message_shortcut_text'] : ''));
        $shortcutLabel = trim((string) (isset($payload['message_shortcut_label']) ? $payload['message_shortcut_label'] : ''));
        if ($shortcutText !== '') {
            $html .= '<details class="ct-next-message"><summary>Next follow-up template' . ($shortcutLabel !== '' ? ' · ' . customerTimelinePreviewEscape($shortcutLabel) : '') . '</summary>'
                . '<div class="ct-message-snapshot-body">' . nl2br(customerTimelinePreviewEscape($shortcutText)) . '</div></details>';
        }
        return $html . '</div>';
    }
}

if (!function_exists('customerTimelinePreviewRenderConversationCard')) {
    /**
     * One follow-up round as a conversation card: what we sent, what the customer said back,
     * the proof, and who handled it. The bookkeeping actions that belong to the same round are
     * folded into a single line at the bottom instead of each taking a row of their own -
     * otherwise a reader scrolls past eight status changes to find one exchange.
     */
    function customerTimelinePreviewRenderConversationCard($connect, $caseRow, $roundRow, $roundNo, $submission, $actions, $roundMap)
    {
        $submission = is_array($submission) ? $submission : array();
        $actions = is_array($actions) ? $actions : array();
        $payload = isset($submission['new_value_decoded']) && is_array($submission['new_value_decoded'])
            ? $submission['new_value_decoded']
            : array();

        $caseName = trim((string) (isset($caseRow['customer_name']) ? $caseRow['customer_name'] : ''));
        $orderNo = trim((string) (isset($caseRow['order_no']) ? $caseRow['order_no'] : ''));
        $roundStatus = customerFollowUpNormalizeStatus(isset($roundRow['round_status']) ? $roundRow['round_status'] : '');
        if ($roundStatus === '') {
            $roundStatus = customerFollowUpNormalizeStatus(isset($caseRow['current_status']) ? $caseRow['current_status'] : '');
        }
        $statusClass = $roundStatus !== '' ? strtolower(str_replace(' ', '-', $roundStatus)) : 'unavailable';
        $statusLabel = $roundStatus !== '' ? $roundStatus : 'Status unavailable';

        $submittedAt = trim((string) (isset($submission['action_date']) ? $submission['action_date'] : '') . ' ' . (isset($submission['action_time']) ? $submission['action_time'] : ''));
        $submittedBy = !empty($submission['action_by']) ? customerTimelinePreviewEscape(customerFollowUpGetUserDisplayName($connect, $submission['action_by'])) : '';

        $sentMessageText = trim((string) (isset($payload['sent_message_text']) ? $payload['sent_message_text'] : ''));
        $sentMessageStatus = strtolower(trim((string) (isset($payload['sent_message_status']) ? $payload['sent_message_status'] : '')));
        $replyText = trim((string) (isset($payload['customer_reply_text']) ? $payload['customer_reply_text'] : ''));
        $replyStatus = strtolower(trim((string) (isset($payload['customer_reply_status']) ? $payload['customer_reply_status'] : '')));
        $attachmentPath = trim((string) (isset($payload['attachment_path']) ? $payload['attachment_path'] : (isset($roundRow['attachment']) ? $roundRow['attachment'] : '')));

        // Facts the person had on hand when this round happened.
        $contextBits = array();
        if ($orderNo !== '') {
            $contextBits[] = 'Order ' . customerTimelinePreviewEscape($orderNo);
        }
        $packageName = trim((string) (isset($caseRow['package_name']) ? $caseRow['package_name'] : ''));
        if ($packageName !== '') {
            $contextBits[] = customerTimelinePreviewEscape($packageName);
        }
        $contactNo = trim((string) (isset($payload['contact_no']) ? $payload['contact_no'] : (isset($caseRow['contact_no']) ? $caseRow['contact_no'] : '')));
        if ($contactNo !== '') {
            $contextBits[] = customerTimelinePreviewEscape($contactNo);
        }
        $nextDate = trim((string) (isset($payload['next_follow_up_date']) ? $payload['next_follow_up_date'] : (isset($roundRow['next_follow_up_date']) ? $roundRow['next_follow_up_date'] : '')));
        if ($nextDate !== '') {
            $contextBits[] = 'Next ' . customerTimelinePreviewEscape($nextDate);
        }

        // Every action on this round other than the submission itself is bookkeeping.
        $bookkeeping = array();
        $approvalNote = '';
        $rejectReason = '';
        foreach ($actions as $actionRow) {
            $actionType = strtolower(trim((string) (isset($actionRow['action_type']) ? $actionRow['action_type'] : '')));
            if (in_array($actionType, array('submit_follow_up', 'resubmit_rejected_follow_up'), true)) {
                continue;
            }
            $actionAt = trim((string) (isset($actionRow['action_date']) ? $actionRow['action_date'] : '') . ' ' . (isset($actionRow['action_time']) ? $actionRow['action_time'] : ''));
            $actionBy = isset($actionRow['action_by']) ? customerFollowUpGetUserDisplayName($connect, $actionRow['action_by']) : '';
            $remark = trim((string) (isset($actionRow['remark']) ? $actionRow['remark'] : ''));
            $bookkeeping[] = array(
                'label' => customerTimelinePreviewActionTitle(isset($actionRow['action_type']) ? $actionRow['action_type'] : ''),
                'at' => $actionAt,
                'by' => $actionBy,
                'remark' => $remark,
            );
            if ($actionType === 'approve_follow_up' && $remark !== '') {
                $approvalNote = $remark;
            }
            if ($actionType === 'reject_follow_up') {
                $rejectReason = $remark !== '' ? $remark : trim((string) (isset($roundRow['reject_reason']) ? $roundRow['reject_reason'] : ''));
            }
        }

        $html = '<article class="ct-event ct-conversation">';
        $html .= '<div class="ct-event-marker" aria-hidden="true"></div>';
        $html .= '<header class="ct-event-header"><div class="ct-event-heading"><span class="ct-kind">Round ' . (int) $roundNo . '</span><h5>'
            . customerTimelinePreviewEscape($caseName !== '' ? $caseName : 'Follow-up case #' . (int) (isset($caseRow['id']) ? $caseRow['id'] : 0))
            . '</h5><span class="ct-review-state ct-review-state-' . customerTimelinePreviewEscape($statusClass) . '">' . customerTimelinePreviewEscape($statusLabel) . '</span></div>'
            . '<time class="ct-event-time">' . customerTimelinePreviewEscape($submittedAt !== '' ? $submittedAt : 'Time unavailable') . '</time></header>';

        if ($submittedBy !== '') {
            $html .= '<div class="ct-event-meta">Submitted by ' . $submittedBy . '</div>';
        }
        if (!empty($contextBits)) {
            $html .= '<div class="ct-context-line">' . implode(' · ', $contextBits) . '</div>';
        }

        // What we sent.
        $html .= '<div class="ct-bubble ct-bubble-out"><span class="ct-bubble-label">We sent</span>';
        if ($sentMessageText !== '') {
            $html .= '<div class="ct-bubble-body">' . nl2br(customerTimelinePreviewEscape($sentMessageText)) . '</div>';
        } elseif ($sentMessageStatus === 'not_sent') {
            $html .= '<div class="ct-bubble-body ct-bubble-muted">No written message - handled by call or another channel.</div>';
        } else {
            $html .= '<div class="ct-bubble-body ct-bubble-muted">No sent-message snapshot was recorded for this round.</div>';
        }
        $html .= '</div>';

        // What the customer said back.
        $html .= '<div class="ct-bubble ct-bubble-in"><span class="ct-bubble-label">Customer replied</span>';
        if ($replyText !== '') {
            $html .= '<div class="ct-bubble-body">' . nl2br(customerTimelinePreviewEscape($replyText)) . '</div>';
        } elseif ($replyStatus === 'recorded') {
            $html .= '<div class="ct-bubble-body ct-bubble-muted">Marked as recorded, but the text is empty.</div>';
        } else {
            $html .= '<div class="ct-bubble-body ct-bubble-muted">Reply not captured for this round. Check the screenshot if one is attached.</div>';
        }
        $html .= '</div>';

        if ($attachmentPath !== '') {
            $html .= customerTimelinePreviewRenderFollowUpAttachment($attachmentPath);
        }

        if ($approvalNote !== '') {
            $html .= '<div class="ct-reviewer-note"><span class="ct-bubble-label">Approval note</span>' . nl2br(customerTimelinePreviewEscape($approvalNote)) . '</div>';
        }
        if ($rejectReason !== '') {
            $html .= '<div class="ct-reviewer-note ct-reviewer-note-reject"><span class="ct-bubble-label">Rejected because</span>' . nl2br(customerTimelinePreviewEscape($rejectReason)) . '</div>';
        }

        $shortcutText = trim((string) (isset($payload['message_shortcut_text']) ? $payload['message_shortcut_text'] : ''));
        if ($shortcutText !== '') {
            $html .= '<details class="ct-next-message"><summary>Next follow-up template</summary>'
                . '<div class="ct-message-snapshot-body">' . nl2br(customerTimelinePreviewEscape($shortcutText)) . '</div></details>';
        }

        if (!empty($bookkeeping)) {
            $html .= '<details class="ct-bookkeeping"><summary>' . count($bookkeeping) . ' system action' . (count($bookkeeping) === 1 ? '' : 's') . ' on this round</summary><ul class="ct-bookkeeping-list">';
            foreach (array_reverse($bookkeeping) as $entry) {
                $html .= '<li><strong>' . customerTimelinePreviewEscape($entry['label']) . '</strong>'
                    . ($entry['at'] !== '' ? ' · ' . customerTimelinePreviewEscape($entry['at']) : '')
                    . ($entry['by'] !== '' ? ' · ' . customerTimelinePreviewEscape($entry['by']) : '')
                    . ($entry['remark'] !== '' ? ' · ' . customerTimelinePreviewEscape($entry['remark']) : '')
                    . '</li>';
            }
            $html .= '</ul></details>';
        }

        return $html . '</article>';
    }
}

if (!function_exists('customerTimelinePreviewCanViewFollowUp')) {
    function customerTimelinePreviewCanViewFollowUp($connect)
    {
        if (!function_exists('checkPinByGroupId') || !function_exists('isActionAllowed')) {
            return false;
        }
        return isActionAllowed('View', checkPinByGroupId($connect, 151));
    }
}

if (!function_exists('customerTimelinePreviewGetReviewPermissions')) {
    function customerTimelinePreviewGetReviewPermissions($connect)
    {
        $userId = defined('USER_ID') ? (int) USER_ID : 0;
        return array(
            'approve' => $userId > 0 && function_exists('customerFollowUpUserHasPinAccess')
                && customerFollowUpUserHasPinAccess($connect, $userId, 11, 151),
            'reject' => $userId > 0 && function_exists('customerFollowUpUserHasPinAccess')
                && customerFollowUpUserHasPinAccess($connect, $userId, 12, 151),
        );
    }
}

if (!function_exists('customerTimelinePreviewIsAjaxRequest')) {
    function customerTimelinePreviewIsAjaxRequest()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return false;
        }
        if (isset($_POST['customer_timeline_ajax']) && (string) $_POST['customer_timeline_ajax'] === '1') {
            return true;
        }
        $requestedWith = isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? strtolower(trim((string) $_SERVER['HTTP_X_REQUESTED_WITH'])) : '';
        if ($requestedWith === 'xmlhttprequest') {
            return true;
        }
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? strtolower((string) $_SERVER['HTTP_ACCEPT']) : '';
        return strpos($accept, 'application/json') !== false;
    }
}

if (!function_exists('customerTimelineHandleFollowUpReviewPost')) {
    function customerTimelineHandleFollowUpReviewPost($connect, $platform, $customerId, $returnUrl)
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['customer_timeline_action'])) {
            return false;
        }

        $isAjax = customerTimelinePreviewIsAjaxRequest();
        $action = trim((string) $_POST['customer_timeline_action']);
        $followUpId = isset($_POST['follow_up_id']) ? (int) $_POST['follow_up_id'] : 0;
        $csrf = isset($_POST['customer_follow_up_csrf']) ? (string) $_POST['customer_follow_up_csrf'] : '';
        $success = false;
        if (empty($_SESSION['customer_follow_up_csrf']) || !hash_equals((string) $_SESSION['customer_follow_up_csrf'], $csrf)) {
            $_SESSION['customer_timeline_flash'] = array('type' => 'danger', 'message' => 'Your session expired. Refresh the page and try again.');
        } elseif (!in_array($action, array('approve_follow_up', 'reject_follow_up'), true)) {
            $_SESSION['customer_timeline_flash'] = array('type' => 'danger', 'message' => 'Invalid Follow-Up review action.');
        } else {
            $caseRow = function_exists('customerFollowUpReadFollowUpCase')
                ? customerFollowUpReadFollowUpCase($connect, $followUpId)
                : array();
            $casePlatform = strtolower(trim((string) (isset($caseRow['platform']) ? $caseRow['platform'] : '')));
            $caseCustomerId = (int) (isset($caseRow['customer_id']) ? $caseRow['customer_id'] : 0);
            if (empty($caseRow) || strtoupper((string) (isset($caseRow['status']) ? $caseRow['status'] : '')) !== 'A'
                || $casePlatform !== strtolower(trim((string) $platform)) || $caseCustomerId !== (int) $customerId) {
                $_SESSION['customer_timeline_flash'] = array('type' => 'danger', 'message' => 'This Follow-Up case does not belong to the displayed customer.');
            } else {
                $roundRow = customerFollowUpFetchCurrentRound($connect, $followUpId, (int) (isset($caseRow['current_round_no']) ? $caseRow['current_round_no'] : 0));
                $roundStatus = customerFollowUpNormalizeStatus(isset($roundRow['round_status']) ? $roundRow['round_status'] : '');
                if (empty($roundRow) || $roundStatus !== 'Pending Approval') {
                    $_SESSION['customer_timeline_flash'] = array('type' => 'danger', 'message' => 'Only a currently pending round can be reviewed.');
                } elseif ($action === 'approve_follow_up') {
                    $result = customerFollowUpApproveRound(
                        $connect,
                        $followUpId,
                        isset($_POST['approval_comment']) ? $_POST['approval_comment'] : '',
                        defined('USER_ID') ? USER_ID : 0,
                        defined('USER_GROUP') ? USER_GROUP : 0,
                        isset($GLOBALS['finance_connect']) ? $GLOBALS['finance_connect'] : null
                    );
                    $success = !empty($result['success']);
                    $_SESSION['customer_timeline_flash'] = array(
                        'type' => $success ? 'success' : 'danger',
                        'message' => isset($result['message']) ? (string) $result['message'] : 'Unable to approve this Follow-Up.',
                    );
                } else {
                    $result = customerFollowUpRejectRound(
                        $connect,
                        $followUpId,
                        isset($_POST['reject_reason']) ? $_POST['reject_reason'] : '',
                        defined('USER_ID') ? USER_ID : 0,
                        defined('USER_GROUP') ? USER_GROUP : 0
                    );
                    $success = !empty($result['success']);
                    $_SESSION['customer_timeline_flash'] = array(
                        'type' => $success ? 'success' : 'danger',
                        'message' => isset($result['message']) ? (string) $result['message'] : 'Unable to reject this Follow-Up.',
                    );
                }
            }
        }

        $flash = isset($_SESSION['customer_timeline_flash']) && is_array($_SESSION['customer_timeline_flash'])
            ? $_SESSION['customer_timeline_flash']
            : array('type' => 'danger', 'message' => 'Unable to complete this Follow-Up action.');

        if ($isAjax) {
            // Rebuild both fragments from the database so the reviewer sees the new round
            // status, the new queue and the appended history without reloading the page.
            // Consume the flash first: the response carries it once, and the rebuilt markup
            // must not print the same message a second time.
            unset($_SESSION['customer_timeline_flash']);
            $fragments = customerTimelinePreviewBuildPageHtml($connect, $platform, $customerId);
            // The page has already been built into the output buffer by the time this runs:
            // menuHeader.php is included near the top of the customer page, long before the
            // review POST is handled. Without discarding that buffer the response would be a
            // whole HTML document followed by the JSON payload, and the browser's
            // JSON.parse would fail with "Unexpected response from the server" even though
            // the action itself succeeded.
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=UTF-8');
            }
            echo json_encode(array(
                'success' => !empty($success) || $flash['type'] === 'success',
                'type' => isset($flash['type']) ? (string) $flash['type'] : 'danger',
                'message' => isset($flash['message']) ? (string) $flash['message'] : '',
                'workflow_html' => isset($fragments['workflow']) ? (string) $fragments['workflow'] : '',
                'timeline_html' => isset($fragments['timeline']) ? (string) $fragments['timeline'] : '',
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $redirectUrl = $returnUrl . '#customer-follow-up-workflow';
        // Same reason as the JSON branch: discard the buffered page so the Location header
        // is not preceded by a full document the browser would otherwise have to parse.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Location: ' . $redirectUrl);
        } else {
            echo '<script>location.replace(' . json_encode($redirectUrl) . ');</script>';
        }
        exit;
    }
}

if (!function_exists('customerTimelinePreviewActionRows')) {
    /**
     * Both the review queue and the timeline need a case's full action history for the same
     * page render, so the rows are fetched once and shared instead of queried twice.
     */
    function customerTimelinePreviewActionRows($connect, $followUpId)
    {
        static $cache = array();
        $followUpId = (int) $followUpId;
        if ($followUpId <= 0 || !function_exists('customerFollowUpFetchActionLogRows')) {
            return array();
        }

        $cacheKey = ($connect instanceof mysqli ? spl_object_hash($connect) : 'none') . '|' . $followUpId;
        if (!array_key_exists($cacheKey, $cache)) {
            $cache[$cacheKey] = customerFollowUpFetchActionLogRows($connect, $followUpId, 0);
        }

        return $cache[$cacheKey];
    }
}

if (!function_exists('customerTimelinePreviewIsRoundMirror')) {
    function customerTimelinePreviewIsRoundMirror($row)
    {
        if (!is_array($row)) {
            return false;
        }
        $sourceType = strtolower(trim((string) (isset($row['source_type']) ? $row['source_type'] : '')));
        if ($sourceType === 'customer_follow_up_round') {
            return true;
        }
        if ($sourceType !== '') {
            return false;
        }
        $history = json_decode((string) (isset($row['follow_up_history']) ? $row['follow_up_history'] : ''), true);
        if (!is_array($history)) {
            return false;
        }
        foreach ($history as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $action = strtolower(trim((string) (isset($entry['action']) ? $entry['action'] : '')));
            if ($action !== '' && $action !== 'updated from customer page' && array_key_exists('detail', $entry)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('customerTimelinePreviewCanIncludeFollowUpRecord')) {
    function customerTimelinePreviewCanIncludeFollowUpRecord($followUpId, $canViewAllFollowUpRecords, $visibleCaseMap)
    {
        $followUpId = (int) $followUpId;
        if ($followUpId <= 0 || $canViewAllFollowUpRecords) {
            return true;
        }
        return is_array($visibleCaseMap) && isset($visibleCaseMap[$followUpId]);
    }
}

if (!function_exists('customerTimelinePreviewDecodeHistory')) {
    function customerTimelinePreviewDecodeHistory($value)
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = json_decode((string) $value, true);
        return is_array($decoded) ? $decoded : array();
    }
}

if (!function_exists('customerTimelinePreviewRenderRevisionHistory')) {
    function customerTimelinePreviewRenderRevisionHistory($row, $connect)
    {
        $history = customerTimelinePreviewDecodeHistory(isset($row['source_history']) ? $row['source_history'] : '');
        if (empty($history)) {
            return '';
        }

        $html = '<details class="ct-revisions"><summary>Record updates (' . count($history) . ')</summary><ol class="ct-revision-list">';
        foreach ($history as $revision) {
            if (!is_array($revision)) {
                continue;
            }
            $actorId = trim((string) (isset($revision['by']) ? $revision['by'] : ''));
            $actor = function_exists('urlGetUserName') ? urlGetUserName($connect, $actorId) : $actorId;
            $html .= '<li><div class="ct-revision-meta">' . customerTimelinePreviewEscape(isset($revision['time']) ? $revision['time'] : 'Time unavailable')
                . ' · ' . customerTimelinePreviewEscape($actor !== '' ? $actor : 'unknown') . '</div>';
            foreach ((isset($revision['changes']) && is_array($revision['changes'])) ? $revision['changes'] : array() as $change) {
                if (!is_array($change)) {
                    continue;
                }
                $field = trim((string) (isset($change['field']) ? $change['field'] : 'Update'));
                $from = trim((string) (isset($change['from']) ? $change['from'] : ''));
                $to = trim((string) (isset($change['to']) ? $change['to'] : ''));
                if ($field === 'Proof') {
                    $from = $from !== '' && $from !== 'No proof' ? basename(str_replace('\\', '/', $from)) : $from;
                    $to = $to !== '' ? basename(str_replace('\\', '/', $to)) : $to;
                }
                $html .= '<div class="ct-revision-change"><strong>' . customerTimelinePreviewEscape($field) . ':</strong> '
                    . customerTimelinePreviewEscape($from !== '' ? $from : 'Not set') . ' <span aria-hidden="true">→</span> '
                    . customerTimelinePreviewEscape($to !== '' ? $to : 'Not set') . '</div>';
            }
            $html .= '</li>';
        }
        $html .= '</ol></details>';
        return $html;
    }
}

if (!function_exists('customerTimelineParseNoteFields')) {
    /**
     * Split a follow-up note into its labelled fields.
     *
     * The note body is written as one run of "Label: value" pairs, so the collapsed
     * preview and the expanded body both showed the same block of field names. Parsing
     * the labels out lets the timeline show a compact field list and keep the message
     * text as its own block.
     *
     * Labels are matched left to right against the raw text, earliest match wins, so a
     * short label can never consume the start of a longer one.
     */
    function customerTimelineParseNoteFields($content)
    {
        $raw = (string) $content;
        if (trim($raw) === '') {
            return array();
        }
        $raw = str_replace(array("\r\n", "\r"), "\n", $raw);

        $labels = array(
            'Message Shortcut Content',
            'Message Shortcut',
            'Follow-Up Date (Before)',
            'Follow-Up Date (After)',
            'Follow-Up Action',
            'Follow-Up Round',
            'Next Follow-Up Date',
            'Follow-Up Date',
            'Customer / Username',
            'WhatsApp / Contact No',
            'Action Time',
            'Action By',
            'Order No',
            'Platform',
            'Reason',
            'Tag (Lost)',
            'Tag',
        );

        $quoted = array();
        foreach ($labels as $label) {
            $quoted[] = preg_quote($label, '/');
        }
        $pattern = '/(?:^|(?<=\s))(' . implode('|', $quoted) . ')\s*:\s*/u';

        if (!preg_match_all($pattern, $raw, $matches, PREG_OFFSET_CAPTURE)) {
            return array();
        }

        $fields = array();
        $count = count($matches[0]);
        for ($i = 0; $i < $count; $i++) {
            $label = $matches[1][$i][0];
            $valueStart = $matches[0][$i][1] + strlen($matches[0][$i][0]);
            $valueEnd = $i + 1 < $count ? $matches[0][$i + 1][1] : strlen($raw);
            $value = trim(substr($raw, $valueStart, $valueEnd - $valueStart));
            $value = trim(preg_replace('/\s+/u', ' ', $value));
            $fields[] = array('label' => $label, 'value' => $value);
        }

        return $fields;
    }
}

if (!function_exists('customerTimelineRenderNoteFields')) {
    /**
     * Render parsed fields as a two-column list, with the message body separated out.
     */
    function customerTimelineRenderNoteFields($fields)
    {
        if (empty($fields)) {
            return '';
        }

        $messageBody = '';
        $rows = array();
        foreach ($fields as $field) {
            if ($field['label'] === 'Message Shortcut Content') {
                $messageBody = $field['value'];
                continue;
            }
            if ($field['value'] === '') {
                continue;
            }
            $rows[] = $field;
        }

        $html = '';
        if (!empty($rows)) {
            $html .= '<dl class="ct-fields">';
            foreach ($rows as $row) {
                $html .= '<div class="ct-field"><dt>' . customerTimelinePreviewEscape($row['label'])
                    . '</dt><dd>' . customerTimelinePreviewEscape($row['value']) . '</dd></div>';
            }
            $html .= '</dl>';
        }

        if ($messageBody !== '') {
            $html .= '<div class="ct-message"><div class="ct-message-label">Messages in this round</div>'
                . '<div class="ct-message-body">' . customerTimelineFormatMessageBody($messageBody) . '</div></div>';
        }

        return $html;
    }
}

if (!function_exists('customerTimelineFormatMessageBody')) {
    /**
     * Give a stored message its paragraphs back.
     *
     * The value is saved with its line breaks flattened, so the body arrives as one
     * unbroken run and nl2br has nothing to break on. Split on sentence ends instead,
     * and treat a run of emoji or a numbered marker as the start of a new line, which
     * is how these templates are written in the editor.
     */
    function customerTimelineFormatMessageBody($body)
    {
        $text = trim((string) $body);
        if ($text === '') {
            return '';
        }

        $text = str_replace(array("\r\n", "\r"), "\n", $text);

        // Already paragraph-separated: just honour the existing breaks.
        if (strpos($text, "\n") !== false) {
            return nl2br(customerTimelinePreviewEscape($text));
        }

        // Many templates carry an explicit divider between the Chinese and English
        // versions, or between sections. That divider survives the flattening, so use
        // it as the paragraph boundary rather than guessing from punctuation.
        $text = preg_replace('/\s*-{3,}\s*/u', "\n---\n", $text);
        // A dash or middot bullet starts a line. Numbered lists are deliberately left
        // alone: the stored text has lost its line breaks and the digits often end up
        // out of order, so guessing an item boundary there invents structure rather
        // than restoring it.
        $text = preg_replace('/\s+(?=[·•]\s)/u', "\n", $text);
        // Break after a sentence end, but only when the next character actually starts a
        // new sentence. A closing bracket or quote belongs to the sentence before it, and
        // a trailing emoji stays with the line it decorates.
        $text = preg_replace('/(?<=[。！？!?])[ \t]*(?=[^\s）)」』”’"\'\]\p{So}])/u', "\n", $text);

        $parts = array();
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if ($line === '---') {
                $parts[] = '<hr class="ct-message-divider" />';
                continue;
            }
            $parts[] = customerTimelinePreviewEscape($line);
        }

        return implode('<br />', $parts);
    }
}

if (!function_exists('customerTimelinePreviewRenderNoteEvent')) {
    function customerTimelinePreviewRenderNoteEvent($connect, $row, $title, $timestamp, $roundLabel = '')
    {
        $content = trim((string) (isset($row['content']) ? $row['content'] : ''));
        $plainContent = function_exists('urlGetUserRecordLogContentPlainText')
            ? trim((string) urlGetUserRecordLogContentPlainText($content))
            : trim(strip_tags($content));
        $createdAt = trim((string) (isset($row['created_at']) ? $row['created_at'] : ''));
        $updatedAt = trim((string) (isset($row['updated_at']) ? $row['updated_at'] : ''));
        $createdById = trim((string) (isset($row['created_by']) ? $row['created_by'] : ''));
        $updatedById = trim((string) (isset($row['updated_by']) ? $row['updated_by'] : ''));
        $createdBy = function_exists('urlGetUserName') ? urlGetUserName($connect, $createdById) : $createdById;
        $updatedBy = function_exists('urlGetUserName') ? urlGetUserName($connect, $updatedById) : $updatedById;
        $attachments = customerTimelinePreviewGetAttachments($row);

        $html = '<article class="ct-event ct-event-note"><div class="ct-event-marker" aria-hidden="true"></div>';
        $html .= '<header class="ct-event-header"><div class="ct-event-heading"><span class="ct-kind">Record</span><h5>' . customerTimelinePreviewEscape($title) . '</h5>';
        if ($roundLabel !== '') {
            $html .= '<span class="ct-context">' . customerTimelinePreviewEscape($roundLabel) . '</span>';
        }
        $html .= '</div><time class="ct-event-time">' . customerTimelinePreviewEscape($timestamp !== '' ? $timestamp : 'Time unavailable') . '</time></header>';

        if ($plainContent !== '') {
            // A follow-up note carries labelled fields; show them as a list and keep the
            // message text in its own block. Printing the raw run inside a <details>
            // summary made the collapsed line repeat the expanded body verbatim.
            $fields = customerTimelineParseNoteFields($content);
            $fieldsHtml = customerTimelineRenderNoteFields($fields);

            if ($fieldsHtml !== '') {
                $html .= '<div class="ct-event-content">' . $fieldsHtml . '</div>';
            } else {
                $contentHtml = function_exists('urlRenderUserRecordLogContentHtml')
                    ? urlRenderUserRecordLogContentHtml($content)
                    : nl2br(customerTimelinePreviewEscape(strip_tags($content)));
                if (function_exists('mb_strlen') ? mb_strlen($plainContent, 'UTF-8') > 260 : strlen($plainContent) > 260) {
                    $excerpt = function_exists('mb_substr') ? mb_substr($plainContent, 0, 260, 'UTF-8') : substr($plainContent, 0, 260);
                    $html .= '<details class="ct-content-details"><summary>' . customerTimelinePreviewEscape($excerpt) . '…</summary><div class="ct-event-content">' . $contentHtml . '</div></details>';
                } else {
                    $html .= '<div class="ct-event-content">' . $contentHtml . '</div>';
                }
            }
        }
        $html .= customerTimelinePreviewRenderAttachmentLinks($attachments);
        $html .= customerTimelinePreviewRenderFollowUpContext($row);
        $html .= customerTimelinePreviewRenderHistoryList($connect, $row);
        $html .= customerTimelinePreviewRenderRecordToolbar($row, array(
            'attachments' => $attachments,
            'attachment_links' => customerTimelinePreviewBuildAttachmentArchive($attachments),
        ));
        $html .= customerTimelinePreviewRenderRevisionHistory($row, $connect);

        if ($updatedAt !== '' && $updatedAt !== $createdAt) {
            $html .= '<div class="ct-event-meta">Created ' . customerTimelinePreviewEscape($createdAt !== '' ? $createdAt : 'time unavailable')
                . ' by ' . customerTimelinePreviewEscape($createdBy !== '' ? $createdBy : 'unknown') . '</div>';
            $html .= '<div class="ct-event-meta">Last updated ' . customerTimelinePreviewEscape($updatedAt)
                . ' by ' . customerTimelinePreviewEscape($updatedBy !== '' ? $updatedBy : 'unknown') . '</div>';
        } else {
            $html .= '<div class="ct-event-meta">Recorded ' . customerTimelinePreviewEscape($createdAt !== '' ? $createdAt : ($timestamp !== '' ? $timestamp : 'time unavailable'))
                . ' by ' . customerTimelinePreviewEscape($createdBy !== '' ? $createdBy : 'unknown') . '</div>';
        }
        return $html . '</article>';
    }
}

if (!function_exists('customerTimelinePreviewRenderActionEvent')) {
    function customerTimelinePreviewRenderActionEvent($connect, $actionRow, $roundNo)
    {
        $actionType = trim((string) (isset($actionRow['action_type']) ? $actionRow['action_type'] : ''));
        $actionBy = trim((string) (isset($actionRow['action_by']) ? $actionRow['action_by'] : ''));
        $actor = $actionBy;
        if ($actionBy !== '' && ctype_digit($actionBy) && function_exists('customerFollowUpGetUserDisplayName')) {
            $actor = customerFollowUpGetUserDisplayName($connect, (int) $actionBy);
        }
        $actionAt = trim((string) (isset($actionRow['action_date']) ? $actionRow['action_date'] : '') . ' ' . (isset($actionRow['action_time']) ? $actionRow['action_time'] : ''));
        $remark = trim((string) (isset($actionRow['remark']) ? $actionRow['remark'] : ''));
        $oldValue = function_exists('customerFollowUpDecodeActionLogPayload')
            ? customerFollowUpDecodeActionLogPayload(isset($actionRow['old_value']) ? $actionRow['old_value'] : '')
            : array();
        $newValue = function_exists('customerFollowUpDecodeActionLogPayload')
            ? customerFollowUpDecodeActionLogPayload(isset($actionRow['new_value']) ? $actionRow['new_value'] : '')
            : array();
        $reviewStateLabels = array(
            'submit_follow_up' => array('Pending Approval', 'pending'),
            'resubmit_rejected_follow_up' => array('Pending Approval', 'pending'),
            'approve_follow_up' => array('Approved', 'approved'),
            'reject_follow_up' => array('Not approved', 'rejected'),
        );
        $reviewState = isset($reviewStateLabels[strtolower($actionType)]) ? $reviewStateLabels[strtolower($actionType)] : array();
        $fieldLabels = array(
            'approval_status' => 'Approval',
            'round_status' => 'Follow-up status',
            'postpone_status' => 'Postponement',
            'cancel_status' => 'Cancellation',
            'next_follow_up_date' => 'Follow-up date',
            'requested_next_follow_up_date' => 'Requested date',
            'approved_next_follow_up_date' => 'Approved date',
            'round_no' => 'Round',
            'contact_no' => 'Contact number',
            'message_shortcut_label' => 'Message shortcut',
            'reject_reason' => 'Rejection reason',
            'postpone_reason' => 'Postponement reason',
            'postpone_reject_reason' => 'Postponement rejection reason',
            'cancel_reason' => 'Cancellation reason',
            'cancel_reject_reason' => 'Cancellation rejection reason',
            'delay_reason' => 'Delay reason',
            'tag_name' => 'Customer tag',
            'tag_action' => 'Tag action',
        );

        $html = '<article class="ct-event ct-event-action"><div class="ct-event-marker" aria-hidden="true"></div>';
        $html .= '<header class="ct-event-header"><div class="ct-event-heading"><span class="ct-kind ct-kind-action">Follow-Up action</span><h5>'
            . customerTimelinePreviewEscape(customerTimelinePreviewActionTitle($actionType)) . '</h5><span class="ct-context">'
            . customerTimelinePreviewEscape('Case #' . (int) (isset($actionRow['follow_up_id']) ? $actionRow['follow_up_id'] : 0) . ($roundNo > 0 ? ' · Round ' . (int) $roundNo : ''))
            . '</span>';
        if (!empty($reviewState)) {
            $html .= '<span class="ct-review-state ct-review-state-' . customerTimelinePreviewEscape($reviewState[1]) . '">' . customerTimelinePreviewEscape($reviewState[0]) . '</span>';
        }
        $html .= '</div><time class="ct-event-time">' . customerTimelinePreviewEscape($actionAt !== '' ? $actionAt : 'Time unavailable') . '</time></header>';
        $html .= '<div class="ct-event-meta">By ' . customerTimelinePreviewEscape($actor !== '' ? $actor : 'unknown') . '</div>';

        $shownFields = array();
        $historyChanges = isset($newValue['history_changes']) && is_array($newValue['history_changes']) ? $newValue['history_changes'] : array();
        if (!empty($historyChanges)) {
            $html .= '<div class="ct-change-list">';
            foreach ($historyChanges as $change) {
                if (!is_array($change)) {
                    continue;
                }
                $field = trim((string) (isset($change['field']) ? $change['field'] : 'Change'));
                $from = trim((string) (isset($change['from']) ? $change['from'] : ''));
                $to = trim((string) (isset($change['to']) ? $change['to'] : ''));
                $shownFields[$field] = true;
                $html .= '<div class="ct-change"><strong>' . customerTimelinePreviewEscape($field) . ':</strong> '
                    . customerTimelinePreviewEscape($from !== '' ? $from : 'Not set') . ' <span aria-hidden="true">→</span> '
                    . customerTimelinePreviewEscape($to !== '' ? $to : 'Not set') . '</div>';
            }
            $html .= '</div>';
        }

        $genericChanges = array();
        foreach ($fieldLabels as $field => $label) {
            if (!array_key_exists($field, $newValue)) {
                continue;
            }
            if (!is_scalar($newValue[$field])) {
                continue;
            }
            $from = trim((string) (isset($oldValue[$field]) && is_scalar($oldValue[$field]) ? $oldValue[$field] : ''));
            $to = trim((string) $newValue[$field]);
            if (strcasecmp($from, $to) === 0 || isset($shownFields[$label])) {
                continue;
            }
            if (in_array($field, array('approval_status', 'round_status', 'postpone_status', 'cancel_status'), true)
                && function_exists('customerFollowUpFormatStateValueLabel')
            ) {
                $from = $from !== '' ? customerFollowUpFormatStateValueLabel($from) : 'Not set';
                $to = $to !== '' ? customerFollowUpFormatStateValueLabel($to) : 'Cleared';
            }
            $genericChanges[] = array('label' => $label, 'from' => $from, 'to' => $to);
        }
        if (!empty($genericChanges)) {
            $html .= '<div class="ct-change-list">';
            foreach ($genericChanges as $change) {
                $html .= '<div class="ct-change"><strong>' . customerTimelinePreviewEscape($change['label']) . ':</strong> '
                    . customerTimelinePreviewEscape($change['from'] !== '' ? $change['from'] : 'Not set') . ' <span aria-hidden="true">→</span> '
                    . customerTimelinePreviewEscape($change['to'] !== '' ? $change['to'] : 'Cleared') . '</div>';
            }
            $html .= '</div>';
        }
        $oldMessage = trim((string) (isset($oldValue['message_shortcut_text']) && is_scalar($oldValue['message_shortcut_text']) ? $oldValue['message_shortcut_text'] : ''));
        $newMessage = trim((string) (isset($newValue['message_shortcut_text']) && is_scalar($newValue['message_shortcut_text']) ? $newValue['message_shortcut_text'] : ''));
        if (in_array(strtolower($actionType), array('submit_follow_up', 'resubmit_rejected_follow_up'), true)) {
            $html .= customerTimelinePreviewRenderMessageSnapshot($newValue, 'Submitted message snapshot');
        } elseif ($newMessage !== '' && $oldMessage !== $newMessage) {
            $html .= '<details class="ct-message-change"><summary>View next follow-up template change</summary>';
            $html .= '<div class="ct-event-content"><strong>Previous:</strong><br>' . nl2br(customerTimelinePreviewEscape($oldMessage !== '' ? $oldMessage : 'Not set')) . '</div>';
            $html .= '<div class="ct-event-content"><strong>Current:</strong><br>' . nl2br(customerTimelinePreviewEscape($newMessage)) . '</div></details>';
        }
        if ($remark !== '') {
            $html .= '<div class="ct-event-content">' . nl2br(customerTimelinePreviewEscape($remark)) . '</div>';
        }
        $attachmentPath = trim((string) (isset($newValue['attachment_path']) ? $newValue['attachment_path'] : ''));
        if ($attachmentPath !== '') {
            $html .= customerTimelinePreviewRenderFollowUpAttachment($attachmentPath);
        }
        return $html . '</article>';
    }
}

if (!function_exists('customerTimelinePreviewBuildHistoryEvents')) {
    function customerTimelinePreviewBuildHistoryEvents($row, $caseRow, $roundNo, $actionEventsExist)
    {
        if (!customerTimelinePreviewIsRoundMirror($row) || $actionEventsExist) {
            return array();
        }
        $history = customerTimelinePreviewDecodeHistory(isset($row['follow_up_history']) ? $row['follow_up_history'] : '');
        if (empty($history)) {
            return array();
        }

        $events = array();
        foreach ($history as $index => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $time = trim((string) (isset($entry['time']) ? $entry['time'] : ''));
            $changes = isset($entry['changes']) && is_array($entry['changes']) ? $entry['changes'] : array();
            $proofs = array();
            foreach ($changes as $change) {
                if (is_array($change)
                    && stripos((string) (isset($change['field']) ? $change['field'] : ''), 'screenshot') !== false
                    && !empty($row['attachment'])
                ) {
                    $proofs[] = $row['attachment'];
                    break;
                }
            }
            $events[] = array(
                'kind' => 'history',
                'row' => $row,
                'history_entry' => $entry,
                'time' => $time !== '' ? $time : (string) (isset($row['created_at']) ? $row['created_at'] : ''),
                'round_no' => (int) $roundNo,
                'follow_up_id' => (int) (isset($row['follow_up_id']) ? $row['follow_up_id'] : 0),
                'proofs' => $proofs,
                'sort_id' => (int) (isset($row['id']) ? $row['id'] : 0) * 1000 + (int) $index,
            );
        }
        return $events;
    }
}

if (!function_exists('customerTimelinePreviewRenderHistoryEvent')) {
    function customerTimelinePreviewRenderHistoryEvent($connect, $event)
    {
        $entry = isset($event['history_entry']) && is_array($event['history_entry']) ? $event['history_entry'] : array();
        $actorId = trim((string) (isset($entry['by']) ? $entry['by'] : ''));
        $actor = function_exists('urlGetUserName') ? urlGetUserName($connect, $actorId) : $actorId;
        $actionLabel = trim((string) (isset($entry['action']) ? $entry['action'] : 'Follow-up updated'));
        $caseId = (int) (isset($event['follow_up_id']) ? $event['follow_up_id'] : 0);
        $roundNo = (int) (isset($event['round_no']) ? $event['round_no'] : 0);

        $html = '<article class="ct-event ct-event-action"><div class="ct-event-marker" aria-hidden="true"></div>';
        $html .= '<header class="ct-event-header"><div class="ct-event-heading"><span class="ct-kind ct-kind-action">Follow-Up action</span><h5>'
            . customerTimelinePreviewEscape($actionLabel) . '</h5><span class="ct-context">'
            . customerTimelinePreviewEscape('Case #' . $caseId . ($roundNo > 0 ? ' · Round ' . $roundNo : ''))
            . '</span></div><time class="ct-event-time">' . customerTimelinePreviewEscape(isset($event['time']) ? $event['time'] : 'Time unavailable') . '</time></header>';
        $html .= '<div class="ct-event-meta">By ' . customerTimelinePreviewEscape($actor !== '' ? $actor : 'unknown') . '</div>';

        $changes = isset($entry['changes']) && is_array($entry['changes']) ? $entry['changes'] : array();
        foreach ($changes as $change) {
            if (!is_array($change)) {
                continue;
            }
            $field = trim((string) (isset($change['field']) ? $change['field'] : 'Change'));
            $from = trim((string) (isset($change['from']) ? $change['from'] : ''));
            $to = trim((string) (isset($change['to']) ? $change['to'] : ''));
            $html .= '<div class="ct-change"><strong>' . customerTimelinePreviewEscape($field) . ':</strong> '
                . customerTimelinePreviewEscape($from !== '' ? $from : 'Not set') . ' <span aria-hidden="true">→</span> '
                . customerTimelinePreviewEscape($to !== '' ? $to : 'Not set') . '</div>';
        }
        $detail = trim((string) (isset($entry['detail']) ? $entry['detail'] : ''));
        if ($detail !== '') {
            $html .= '<div class="ct-event-content">' . customerTimelinePreviewEscape($detail) . '</div>';
        }
        $html .= customerTimelinePreviewRenderAttachmentLinks(isset($event['proofs']) ? $event['proofs'] : array());
        return $html . '</article>';
    }
}

if (!function_exists('customerTimelinePreviewRenderFollowUpWorkflow')) {
    function customerTimelinePreviewRenderFollowUpWorkflow($connect, $platform, $customerId, $followUpRows, $permissions)
    {
        $caseDetails = array();
        $pendingCount = 0;
        foreach ($followUpRows as $followUpRow) {
            $followUpId = (int) (isset($followUpRow['id']) ? $followUpRow['id'] : 0);
            if ($followUpId <= 0) {
                continue;
            }
            $roundNo = (int) (isset($followUpRow['current_round_no']) ? $followUpRow['current_round_no'] : 0);
            $roundRow = customerFollowUpFetchCurrentRound($connect, $followUpId, $roundNo);
            if (empty($roundRow)) {
                continue;
            }
            $roundStatus = customerFollowUpNormalizeStatus(isset($roundRow['round_status']) ? $roundRow['round_status'] : '');
            $currentRoundId = (int) (isset($roundRow['id']) ? $roundRow['id'] : 0);
            $roundNumberMap = $currentRoundId > 0 ? array($currentRoundId => $roundNo) : array();
            if (defined('CUSTOMER_FOLLOW_UP_ROUND') && customerTimelinePreviewTableExists($connect, CUSTOMER_FOLLOW_UP_ROUND)) {
                $roundTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) CUSTOMER_FOLLOW_UP_ROUND);
                $roundResult = mysqli_query($connect, "SELECT `id`, `round_no` FROM `" . $roundTable . "` WHERE `follow_up_id`=" . $followUpId . " AND `status`='A' ORDER BY `round_no` DESC, `id` DESC");
                if ($roundResult) {
                    while ($roundIndexRow = mysqli_fetch_assoc($roundResult)) {
                        $roundNumberMap[(int) $roundIndexRow['id']] = (int) $roundIndexRow['round_no'];
                    }
                }
            }
            $actionRows = customerTimelinePreviewActionRows($connect, $followUpId);
            $allRoundActions = array();
            $latestSubmission = array();
            foreach ($actionRows as $actionRow) {
                $actionRoundId = (int) (isset($actionRow['round_id']) ? $actionRow['round_id'] : 0);
                $actionRow['round_no'] = isset($roundNumberMap[$actionRoundId]) ? (int) $roundNumberMap[$actionRoundId] : 0;
                $actionRow['new_value_decoded'] = customerFollowUpDecodeActionLogPayload(isset($actionRow['new_value']) ? $actionRow['new_value'] : '');
                $allRoundActions[] = $actionRow;
                if ($actionRoundId === $currentRoundId
                    && empty($latestSubmission)
                    && in_array(strtolower(trim((string) (isset($actionRow['action_type']) ? $actionRow['action_type'] : ''))), array('submit_follow_up', 'resubmit_rejected_follow_up'), true)
                ) {
                    $latestSubmission = $actionRow;
                }
            }
            $caseDetails[] = array(
                'case' => $followUpRow,
                'round' => $roundRow,
                'round_no' => $roundNo,
                'round_status' => $roundStatus !== '' ? $roundStatus : customerFollowUpNormalizeStatus(isset($followUpRow['current_status']) ? $followUpRow['current_status'] : ''),
                'actions' => $allRoundActions,
                'submission' => $latestSubmission,
                'can_manage' => function_exists('customerFollowUpCanUserManageCase')
                    && customerFollowUpCanUserManageCase($followUpRow, defined('USER_ID') ? USER_ID : 0, defined('USER_GROUP') ? USER_GROUP : 0, $connect),
            );
            if ($roundStatus === 'Pending Approval') {
                $pendingCount++;
            }
        }

        if (empty($_SESSION['customer_follow_up_csrf'])) {
            $_SESSION['customer_follow_up_csrf'] = bin2hex(random_bytes(32));
        }
        $csrf = customerTimelinePreviewEscape($_SESSION['customer_follow_up_csrf']);
        $flash = isset($_SESSION['customer_timeline_flash']) && is_array($_SESSION['customer_timeline_flash']) ? $_SESSION['customer_timeline_flash'] : array();
        unset($_SESSION['customer_timeline_flash']);
        $permissions = is_array($permissions) ? $permissions : array();
        $canApprove = !empty($permissions['approve']);
        $canReject = !empty($permissions['reject']);
        ?>
        <section class="customer-follow-up-workflow" id="customer-follow-up-workflow" aria-labelledby="customer-follow-up-workflow-title">
            <style>
                .customer-follow-up-workflow { --fu-ink:#183849; --fu-muted:#617887; --fu-line:#d7e2e8; --fu-paper:#fff; margin:1.5rem 0 1.8rem; color:var(--fu-ink); }
                .customer-follow-up-workflow .fu-hero { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; padding:1rem 1.15rem; border-radius:.55rem .55rem 0 0; background:#173b50; color:#fff; }
                .customer-follow-up-workflow .fu-hero h4 { margin:0; font-size:1.25rem; font-weight:750; }
                .customer-follow-up-workflow .fu-hero p { margin:.3rem 0 0; color:#d5e4eb; max-width:58rem; }
                .customer-follow-up-workflow .fu-counts { display:flex; flex-wrap:wrap; gap:.45rem; }
                .customer-follow-up-workflow .fu-count { border:1px solid rgba(255,255,255,.35); border-radius:999px; padding:.24rem .65rem; font-size:.82rem; white-space:nowrap; }
                .customer-follow-up-workflow .fu-body { padding:1rem; border:1px solid var(--fu-line); border-top:0; background:#f7fafb; }
                .customer-follow-up-workflow .fu-flash { margin-bottom:1rem; padding:.7rem .9rem; border-radius:.35rem; background:#eaf5ed; border:1px solid #b8d8bf; }
                .customer-follow-up-workflow .fu-flash.danger { background:#fff1ef; border-color:#e8c0b9; }
                .customer-follow-up-workflow .fu-section-title { display:flex; align-items:center; gap:.55rem; margin:0 0 .75rem; font-size:1.05rem; font-weight:750; }
                .customer-follow-up-workflow .fu-queue { padding:.9rem; margin:0 0 1.1rem; border:1px solid #e9c89f; border-left:5px solid #b6752b; border-radius:.4rem; background:#fffaf3; }
                .customer-follow-up-workflow .fu-queue-empty { color:var(--fu-muted); padding:.35rem 0; }
                .customer-follow-up-workflow .fu-review-card,.customer-follow-up-workflow .fu-case-card { background:var(--fu-paper); border:1px solid var(--fu-line); border-radius:.4rem; padding:.9rem; margin:.65rem 0; }
                .customer-follow-up-workflow .fu-review-card { border-left:4px solid #d08b3f; }
                .customer-follow-up-workflow .fu-card-top { display:flex; justify-content:space-between; align-items:flex-start; gap:.75rem; flex-wrap:wrap; }
                .customer-follow-up-workflow .fu-card-top h6 { margin:0; font-size:1rem; font-weight:750; }
                .customer-follow-up-workflow .fu-meta { color:var(--fu-muted); font-size:.84rem; margin-top:.28rem; overflow-wrap:anywhere; }
                .customer-follow-up-workflow .fu-status { display:inline-flex; border-radius:999px; padding:.24rem .62rem; font-size:.78rem; font-weight:750; background:#edf2f4; color:#465e6a; white-space:nowrap; }
                .customer-follow-up-workflow .fu-status.pending,.customer-follow-up-workflow .fu-status.pending-approval { background:#fff0d9; color:#87531d; }
                .customer-follow-up-workflow .fu-status.approved { background:#e6f3e9; color:#2e693b; }
                .customer-follow-up-workflow .fu-status.rejected { background:#fbe9e7; color:#a03f35; }
                .customer-follow-up-workflow .fu-case-list { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,390px),1fr)); gap:.65rem; }
                .customer-follow-up-workflow .fu-case-card { margin:0; }
                .customer-follow-up-workflow .fu-case-card summary { cursor:pointer; list-style:none; }
                .customer-follow-up-workflow .fu-case-card summary::-webkit-details-marker { display:none; }
                .customer-follow-up-workflow .fu-case-card summary:after { content:'View record details +'; display:block; margin-top:.55rem; color:#2d6683; font-size:.83rem; font-weight:700; }
                .customer-follow-up-workflow .fu-case-card[open] summary:after { content:'Hide record details −'; }
                .customer-follow-up-workflow .fu-history { border-top:1px solid #e6edf1; margin-top:.75rem; padding-top:.6rem; }
                .customer-follow-up-workflow .fu-history-item { padding:.55rem 0; border-bottom:1px solid #edf1f3; }
                .customer-follow-up-workflow .fu-history-item:last-child { border-bottom:0; }
                .customer-follow-up-workflow .fu-history-title { font-weight:700; }
                .customer-follow-up-workflow .fu-actions { display:flex; flex-wrap:wrap; gap:.45rem; margin-top:.8rem; }
                .customer-follow-up-workflow .fu-review-form { margin-top:.8rem; padding-top:.75rem; border-top:1px solid #ead9c3; }
                .customer-follow-up-workflow .fu-review-form textarea { width:100%; min-height:4.5rem; margin:.35rem 0; }
                .customer-follow-up-workflow .ct-message-snapshot { margin-top:.75rem; padding:.65rem .75rem; border:1px solid #e5ebee; border-radius:.35rem; background:#fbfcfd; }
                .customer-follow-up-workflow .ct-message-snapshot-title { font-size:.83rem; font-weight:750; color:#425e6e; }
                .customer-follow-up-workflow .ct-message-snapshot-details,.customer-follow-up-workflow .ct-next-message { margin-top:.35rem; }
                .customer-follow-up-workflow .ct-message-snapshot-details summary,.customer-follow-up-workflow .ct-next-message summary { cursor:pointer; color:#285b78; font-size:.84rem; font-weight:700; }
                .customer-follow-up-workflow .ct-message-snapshot-body { max-height:20rem; overflow:auto; margin-top:.4rem; padding:.65rem; border-left:3px solid #9ebdcd; background:#f3f8fa; white-space:pre-wrap; overflow-wrap:anywhere; }
                .customer-follow-up-workflow .ct-message-snapshot-empty { margin-top:.35rem; color:#6a7d89; font-size:.84rem; }
                .customer-follow-up-workflow .ct-proof-image { display:flex; align-items:center; gap:.45rem; max-width:min(100%, 19rem); padding:.28rem .42rem; border:1px solid #cbdbe4; border-radius:.32rem; background:#fff; color:#285b78; text-align:left; cursor:zoom-in; }
                .customer-follow-up-workflow .ct-proof-image img { width:3.2rem; height:2.4rem; object-fit:cover; border-radius:.2rem; background:#edf2f4; }
                .customer-follow-up-workflow .ct-proof-image span { font-size:.8rem; overflow-wrap:anywhere; }
                .customer-follow-up-workflow .ct-message-snapshot-title { font-size:.83rem; font-weight:750; color:#425e6e; }
                .customer-follow-up-workflow .fu-message-snapshot details { margin-top:.35rem; }
                .customer-follow-up-workflow .fu-message-snapshot summary { cursor:pointer; color:#285b78; font-size:.84rem; font-weight:700; }
                .customer-follow-up-workflow .fu-message-body { white-space:pre-wrap; overflow-wrap:anywhere; padding:.7rem; margin-top:.4rem; border-left:3px solid #aac6d4; background:#f3f8fa; }
                .customer-follow-up-workflow .fu-muted { color:var(--fu-muted); font-size:.84rem; }
                .customer-follow-up-workflow .fu-link { display:inline-flex; align-items:center; border:1px solid #bdd0da; border-radius:.28rem; padding:.34rem .6rem; background:#fff; color:#245a76; text-decoration:none; font-weight:700; }
                .customer-follow-up-workflow .ct-lightbox[hidden] { display:none; }
                .customer-follow-up-workflow .ct-lightbox { position:fixed; inset:0; z-index:10000; display:flex; align-items:center; justify-content:center; padding:1rem; background:rgba(9,20,27,.88); }
                .customer-follow-up-workflow .ct-lightbox-panel { position:relative; display:flex; flex-direction:column; align-items:center; max-width:96vw; max-height:96vh; }
                .customer-follow-up-workflow .ct-lightbox-panel img { display:block; max-width:92vw; max-height:86vh; object-fit:contain; background:#fff; }
                .customer-follow-up-workflow .ct-lightbox-caption { margin-top:.5rem; color:#fff; font-size:.9rem; text-align:center; overflow-wrap:anywhere; }
                .customer-follow-up-workflow .ct-lightbox-close { position:absolute; top:-.7rem; right:-.7rem; width:2.25rem; height:2.25rem; border:0; border-radius:50%; background:#fff; color:#173b50; font-size:1.35rem; font-weight:700; cursor:pointer; }
                .customer-follow-up-workflow .fu-review-feedback { margin-top:.6rem; padding:.5rem .7rem; border-radius:.3rem; font-size:.86rem; background:#eaf5ed; border:1px solid #b8d8bf; color:#2e693b; }
                .customer-follow-up-workflow .fu-review-feedback.danger { background:#fff1ef; border-color:#e8c0b9; color:#a03f35; }
                .customer-follow-up-workflow .fu-review-form[aria-busy="true"] { opacity:.6; }
                .customer-follow-up-workflow .fu-review-form[aria-busy="true"] button[type="submit"] { cursor:progress; }
                .customer-follow-up-workflow .fu-flash[hidden] { display:none; }
                @media (max-width:575px) { .customer-follow-up-workflow .fu-body { padding:.65rem; } .customer-follow-up-workflow .fu-review-card,.customer-follow-up-workflow .fu-case-card { padding:.7rem; } }
            </style>
            <div class="fu-hero">
                <div><h4 id="customer-follow-up-workflow-title">Follow-Up Records &amp; Approval Queue</h4><p>See each current case and round status, open the complete action history, and review submitted message snapshots and proof before approving or rejecting.</p></div>
                <div class="fu-counts"><span class="fu-count"><?php echo count($caseDetails); ?> Follow-Up cases</span><span class="fu-count"><?php echo $pendingCount; ?> pending approval</span></div>
            </div>
            <div class="fu-body">
                <?php if (!empty($flash)) { ?><div class="fu-flash <?php echo customerTimelinePreviewEscape(isset($flash['type']) ? $flash['type'] : ''); ?>" role="status" data-ct-flash><?php echo customerTimelinePreviewEscape(isset($flash['message']) ? $flash['message'] : ''); ?></div><?php } ?>
                <div class="fu-flash" role="status" aria-live="polite" data-ct-flash data-ct-flash-live hidden></div>
                <section class="fu-queue" aria-labelledby="customer-follow-up-queue-title">
                    <h5 class="fu-section-title" id="customer-follow-up-queue-title">Pending Approval Queue <span class="fu-status pending"><?php echo $pendingCount; ?> waiting</span></h5>
                    <?php if ($pendingCount === 0) { ?><div class="fu-queue-empty">No active Follow-Up round is waiting for approval for this customer.</div><?php } ?>
                    <?php foreach ($caseDetails as $detail) {
                        if ($detail['round_status'] !== 'Pending Approval') { continue; }
                        $case = $detail['case'];
                        $round = $detail['round'];
                        $submission = $detail['submission'];
                        $payload = isset($submission['new_value_decoded']) && is_array($submission['new_value_decoded']) ? $submission['new_value_decoded'] : array();
                        $attachmentPath = trim((string) (isset($payload['attachment_path']) ? $payload['attachment_path'] : (isset($round['attachment']) ? $round['attachment'] : '')));
                        $followUpId = (int) $case['id'];
                        $roundNo = (int) $detail['round_no'];
                        $caseName = trim((string) (isset($case['customer_name']) ? $case['customer_name'] : ''));
                        $orderNo = trim((string) (isset($case['order_no']) ? $case['order_no'] : ''));
                        $actorName = !empty($submission['action_by']) ? customerFollowUpGetUserDisplayName($connect, $submission['action_by']) : '';
                        ?>
                        <article class="fu-review-card">
                            <div class="fu-card-top"><div><h6><?php echo customerTimelinePreviewEscape($caseName !== '' ? $caseName : 'Follow-Up Case #' . $followUpId); ?></h6><div class="fu-meta">Case #<?php echo $followUpId; ?> · Round <?php echo $roundNo; ?><?php echo $orderNo !== '' ? ' · Order ' . customerTimelinePreviewEscape($orderNo) : ''; ?></div><div class="fu-meta">Submitted <?php echo customerTimelinePreviewEscape(trim((string) (isset($submission['action_date']) ? $submission['action_date'] : '') . ' ' . (isset($submission['action_time']) ? $submission['action_time'] : '')) ?: 'time unavailable'); ?><?php echo $actorName !== '' ? ' by ' . customerTimelinePreviewEscape($actorName) : ''; ?></div></div><span class="fu-status pending">Pending Approval</span></div>
                            <?php echo customerTimelinePreviewRenderMessageSnapshot($payload); ?>
                            <?php echo customerTimelinePreviewRenderFollowUpAttachment($attachmentPath); ?>
                            <?php if ($canApprove || $canReject) { ?>
                                <div class="fu-actions"><span class="fu-muted">Review controls</span></div>
                                <?php if ($canApprove) { ?><form method="post" action="" class="fu-review-form" data-ct-review-form data-ct-review-action="approve"><input type="hidden" name="customer_timeline_action" value="approve_follow_up"><input type="hidden" name="id" value="<?php echo (int) $customerId; ?>"><input type="hidden" name="follow_up_id" value="<?php echo $followUpId; ?>"><input type="hidden" name="customer_follow_up_csrf" value="<?php echo $csrf; ?>"><label for="ct-approval-comment-<?php echo $followUpId; ?>">Approval note (optional)</label><textarea class="form-control" id="ct-approval-comment-<?php echo $followUpId; ?>" name="approval_comment" maxlength="4000" placeholder="Add a note for this approval"></textarea><button type="submit" class="btn btn-sm btn-success">Approve this round</button></form><?php } ?>
                                <?php if ($canReject) { ?><form method="post" action="" class="fu-review-form" data-ct-review-form data-ct-review-action="reject"><input type="hidden" name="customer_timeline_action" value="reject_follow_up"><input type="hidden" name="id" value="<?php echo (int) $customerId; ?>"><input type="hidden" name="follow_up_id" value="<?php echo $followUpId; ?>"><input type="hidden" name="customer_follow_up_csrf" value="<?php echo $csrf; ?>"><label for="ct-reject-reason-<?php echo $followUpId; ?>">Rejection reason (required)</label><textarea class="form-control" id="ct-reject-reason-<?php echo $followUpId; ?>" name="reject_reason" maxlength="4000" required placeholder="Explain what needs correction"></textarea><button type="submit" class="btn btn-sm btn-outline-danger">Reject and return</button></form><?php } ?>
                                <div class="fu-review-feedback" data-ct-review-feedback role="status" aria-live="polite" hidden></div>
                            <?php } else { ?><div class="fu-muted mt-2">This round is waiting for an authorized reviewer. You can view the submission but cannot approve or reject it with your current permissions.</div><?php } ?>
                        </article>
                    <?php } ?>
                </section>

                <section aria-labelledby="customer-follow-up-records-title">
                    <h5 class="fu-section-title" id="customer-follow-up-records-title">Follow-Up Records</h5>
                    <?php if (empty($caseDetails)) { ?><div class="fu-queue-empty">No active Follow-Up cases are linked to this platform customer.</div><?php } else { ?>
                        <div class="fu-case-list">
                            <?php foreach ($caseDetails as $detail) {
                                $case = $detail['case'];
                                $round = $detail['round'];
                                $followUpId = (int) $case['id'];
                                $roundNo = (int) $detail['round_no'];
                                $roundStatus = $detail['round_status'];
                                $statusClass = strtolower(str_replace(' ', '-', $roundStatus));
                                $caseName = trim((string) (isset($case['customer_name']) ? $case['customer_name'] : ''));
                                $orderNo = trim((string) (isset($case['order_no']) ? $case['order_no'] : ''));
                                $workspaceUrl = rtrim((string) SITEURL, '/') . '/customer/customer_follow_up_list.php?follow_up_id=' . $followUpId . '&round_id=' . (int) (isset($round['id']) ? $round['id'] : 0);
                                ?>
                                <details class="fu-case-card">
                                    <summary><div class="fu-card-top"><div><h6><?php echo customerTimelinePreviewEscape($caseName !== '' ? $caseName : 'Follow-Up Case #' . $followUpId); ?></h6><div class="fu-meta">Case #<?php echo $followUpId; ?> · Round <?php echo $roundNo; ?><?php echo $orderNo !== '' ? ' · Order ' . customerTimelinePreviewEscape($orderNo) : ''; ?></div></div><span class="fu-status <?php echo customerTimelinePreviewEscape($statusClass); ?>"><?php echo customerTimelinePreviewEscape($roundStatus !== '' ? $roundStatus : 'Status unavailable'); ?></span></div></summary>
                                    <div class="fu-history">
                                        <div class="fu-meta">Next follow-up date: <?php echo customerTimelinePreviewEscape(isset($round['next_follow_up_date']) ? $round['next_follow_up_date'] : 'Not scheduled'); ?></div>
                                        <?php if (!empty($detail['can_manage'])) { ?><div class="fu-actions"><a class="fu-link" href="<?php echo customerTimelinePreviewEscape($workspaceUrl); ?>">Open case to submit / appeal</a></div><?php } ?>
                                        <h6 class="mt-3 mb-2">Case action history across rounds</h6>
                                        <?php if (empty($detail['actions'])) { ?><div class="fu-muted">No action history is recorded for this case yet.</div><?php } else { ?>
                                            <?php foreach (array_reverse($detail['actions']) as $actionRow) {
                                                $actionLabel = customerTimelinePreviewActionTitle(isset($actionRow['action_type']) ? $actionRow['action_type'] : '');
                                                $actionAt = trim((string) (isset($actionRow['action_date']) ? $actionRow['action_date'] : '') . ' ' . (isset($actionRow['action_time']) ? $actionRow['action_time'] : ''));
                                                $actionBy = isset($actionRow['action_by']) ? customerFollowUpGetUserDisplayName($connect, $actionRow['action_by']) : '';
                                                $roundLabel = (int) (isset($actionRow['round_no']) ? $actionRow['round_no'] : 0) > 0 ? ' · Round ' . (int) $actionRow['round_no'] : '';
                                                $payload = isset($actionRow['new_value_decoded']) && is_array($actionRow['new_value_decoded']) ? $actionRow['new_value_decoded'] : array();
                                                ?>
                                                <div class="fu-history-item"><div class="fu-history-title"><?php echo customerTimelinePreviewEscape($actionLabel); ?></div><div class="fu-meta"><?php echo customerTimelinePreviewEscape($actionAt !== '' ? $actionAt : 'Time unavailable'); ?><?php echo customerTimelinePreviewEscape($roundLabel); ?><?php echo $actionBy !== '' ? ' · ' . customerTimelinePreviewEscape($actionBy) : ''; ?><?php echo trim((string) (isset($actionRow['remark']) ? $actionRow['remark'] : '')) !== '' ? ' · ' . customerTimelinePreviewEscape($actionRow['remark']) : ''; ?></div>
                                                    <?php if (in_array(strtolower(trim((string) (isset($actionRow['action_type']) ? $actionRow['action_type'] : ''))), array('submit_follow_up', 'resubmit_rejected_follow_up'), true)) { ?>
                                                        <?php echo customerTimelinePreviewRenderMessageSnapshot($payload, 'Submitted message snapshot'); ?>
                                                        <?php echo customerTimelinePreviewRenderFollowUpAttachment(isset($payload['attachment_path']) ? $payload['attachment_path'] : ''); ?>
                                                    <?php } ?>
                                                </div>
                                            <?php } ?>
                                        <?php } ?>
                                    </div>
                                </details>
                            <?php } ?>
                        </div>
                    <?php } ?>
                </section>
            </div>
            <?php echo customerTimelinePreviewRenderLightboxMarkup(); ?>
            <?php echo customerTimelinePreviewRenderReviewScript(); ?>
        </section>
        <?php
    }
}

if (!function_exists('customerTimelinePreviewIsActionAllowed')) {
    function customerTimelinePreviewIsActionAllowed($connect)
    {
        if (!function_exists('checkPinByGroupId') || !function_exists('isActionAllowed')) {
            return false;
        }
        return isActionAllowed('View', checkPinByGroupId($connect, 38));
    }
}

if (!function_exists('customerTimelinePreviewCanManageRecords')) {
    function customerTimelinePreviewCanManageRecords($connect, $canManageRecords)
    {
        // $canManageRecords is resolved on the customer page (it already knows the page
        // action it opened with) and passed in by the caller.
        return $canManageRecords && customerTimelinePreviewIsActionAllowed($connect);
    }
}

if (!function_exists('customerTimelinePreviewCanEditRecord')) {
    function customerTimelinePreviewCanEditRecord($row)
    {
        $createdAt = trim((string) (isset($row['created_at']) ? $row['created_at'] : ''));
        return $createdAt !== '' && function_exists('urlWithin3Days') && urlWithin3Days($createdAt);
    }
}

if (!function_exists('customerTimelinePreviewRenderFollowUpContext')) {
    /**
     * The follow-up round, calendar day and note an entry was saved with, as the old log
     * list printed them under the content. Read-only here: the scheduler that moves the
     * date stays where it already lives.
     */
    function customerTimelinePreviewRenderFollowUpContext($row)
    {
        $items = array();
        $nextFollowUpDate = trim((string) (isset($row['next_follow_up_date']) ? $row['next_follow_up_date'] : ''));
        if ($nextFollowUpDate !== '') {
            $items[] = 'Next follow-up: ' . $nextFollowUpDate;
        }
        $followUpTimes = trim((string) (isset($row['follow_up_times']) ? $row['follow_up_times'] : ''));
        if ($followUpTimes !== '') {
            $items[] = 'Round: ' . $followUpTimes;
        }
        $followUpDay = trim((string) (isset($row['follow_up_day']) ? $row['follow_up_day'] : ''));
        if ($followUpDay !== '') {
            $items[] = 'Follow-up day: ' . $followUpDay;
        }
        if (empty($items)) {
            return '';
        }

        return '<div class="ct-event-meta">' . customerTimelinePreviewEscape(implode(' · ', $items)) . '</div>';
    }
}

if (!function_exists('customerTimelinePreviewRenderHistoryList')) {
    /**
     * The round changes an entry has been through, printed from follow_up_history.
     *
     * The old list kept these updates alive with the entry. The timeline reuses the row
     * instead of creating a second note for the same round, so without this block a
     * rescheduled round would silently lose the record of when and by whom it moved.
     */
    function customerTimelinePreviewRenderHistoryList($connect, $row)
    {
        $history = customerTimelinePreviewDecodeHistory(isset($row['follow_up_history']) ? $row['follow_up_history'] : '');
        if (empty($history)) {
            return '';
        }

        $items = '';
        foreach ($history as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $by = trim((string) (isset($entry['by']) ? $entry['by'] : ''));
            if ($by !== '' && ctype_digit($by) && function_exists('customerFollowUpGetUserDisplayName')) {
                $by = customerFollowUpGetUserDisplayName($connect, (int) $by);
            }
            $items .= '<li><div class="ct-revision-meta">' . customerTimelinePreviewEscape(trim((string) (isset($entry['time']) ? $entry['time'] : 'Time unavailable')))
                . ' · ' . customerTimelinePreviewEscape(trim((string) (isset($entry['action']) ? $entry['action'] : 'Updated')))
                . ($by !== '' ? ' · ' . customerTimelinePreviewEscape($by) : '') . '</div>';
            foreach ((isset($entry['changes']) && is_array($entry['changes'])) ? $entry['changes'] : array() as $change) {
                if (!is_array($change)) {
                    continue;
                }
                $field = trim((string) (isset($change['field']) ? $change['field'] : 'Update'));
                $from = trim((string) (isset($change['from']) ? $change['from'] : ''));
                $to = trim((string) (isset($change['to']) ? $change['to'] : ''));
                $items .= '<div class="ct-revision-change"><strong>' . customerTimelinePreviewEscape($field) . ':</strong> '
                    . customerTimelinePreviewEscape($from !== '' ? $from : 'Not set') . ' <span aria-hidden="true">→</span> '
                    . customerTimelinePreviewEscape($to !== '' ? $to : 'Not set') . '</div>';
            }
            $items .= '</li>';
        }
        if ($items === '') {
            return '';
        }

        $count = count($history);
        return '<details class="ct-revisions"><summary>Updates that reused this entry (' . (int) $count . ')</summary><ol class="ct-revision-list">' . $items . '</ol></details>';
    }
}

if (!function_exists('customerTimelinePreviewBuildAttachmentArchive')) {
    /**
     * What the edit form needs to show a saved file: its stored name and the URL the
     * preview links already use. Keeping both means an edit can keep or drop a file
     * without re-deriving the web path.
     */
    function customerTimelinePreviewBuildAttachmentArchive($attachments)
    {
        if (!is_array($attachments) || empty($attachments) || !function_exists('urlBuildUserRecordLogAttachmentUrl')) {
            return array();
        }
        $uploadWebDir = function_exists('urlGetUserRecordLogUploadWebDir') ? urlGetUserRecordLogUploadWebDir() : '';
        $archive = array();
        foreach ($attachments as $attachment) {
            $archive[] = array(
                'name' => (string) $attachment,
                'url' => (string) urlBuildUserRecordLogAttachmentUrl($attachment, $uploadWebDir),
            );
        }
        return $archive;
    }
}

if (!function_exists('customerTimelinePreviewRenderRecordToolbar')) {
    function customerTimelinePreviewRenderRecordToolbar($row, $archive = array())
    {
        $recordId = (int) (isset($row['id']) ? $row['id'] : 0);
        if ($recordId <= 0) {
            return '';
        }

        // The tools belong to the entry, so each one carries what the edit form needs to
        // load: the content, the follow-up it was saved with, and the files already on it.
        $payload = array(
            'id' => $recordId,
            'content' => isset($row['content']) ? (string) $row['content'] : '',
            'message_shortcut_id' => (int) (isset($row['message_shortcut_id']) ? $row['message_shortcut_id'] : 0),
            'next_follow_up_date' => isset($row['next_follow_up_date']) ? (string) $row['next_follow_up_date'] : '',
            'follow_up_times' => isset($row['follow_up_times']) ? (string) $row['follow_up_times'] : '',
            'follow_up_day' => isset($row['follow_up_day']) ? (string) $row['follow_up_day'] : '',
            'follow_up_id' => (int) (isset($row['follow_up_id']) ? $row['follow_up_id'] : 0),
            'attachments' => array_values((array) (isset($archive['attachments']) ? $archive['attachments'] : array())),
            'attachment_links' => (array) (isset($archive['attachment_links']) ? $archive['attachment_links'] : array()),
        );
        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $buttons = '';
        // Editing stops three days after the entry was created, exactly as it did in the
        // old list. The save handler enforces the same rule; this only avoids offering a
        // button the server would refuse.
        if (customerTimelinePreviewCanEditRecord($row)) {
            $buttons .= '<button type="button" class="btn btn-rounded btn-warning ct-record-btn" data-ct-record-edit="' . $recordId . '"'
                . ' data-ct-record-payload="' . customerTimelinePreviewEscape($payloadJson) . '">Edit record</button>';
        }
        $buttons .= '<button type="button" class="btn btn-rounded btn-danger ct-record-btn" data-ct-record-delete="' . $recordId . '"'
            . ' data-ct-record-label="' . customerTimelinePreviewEscape(function_exists('urlGetUserRecordLogContentPlainText') ? mb_substr(urlGetUserRecordLogContentPlainText(isset($row['content']) ? $row['content'] : ''), 0, 60, 'UTF-8') : '') . '">Delete</button>';

        return '<div class="ct-record-tools"><span class="ct-record-tools-label">Entry tools</span>' . $buttons . '</div>';
    }
}

if (!function_exists('customerTimelinePreviewRenderRecordForm')) {
    /**
     * Add / edit one entry, in the timeline itself.
     *
     * This replaces the old "Add / Edit User Log" form. It posts through fetch instead of a
     * normal submit so the page stays where the reader left it, and the server answers with
     * both fragments, the same way the approval forms already do.
     */
    function customerTimelinePreviewRenderRecordForm($connect, $platform, $customerId, $csrf, $canManage)
    {
        if (!$canManage) {
            return '';
        }

        $platform = strtolower(trim((string) $platform));
        $customerColumn = customerTimelinePreviewGetCustomerColumn($platform);
        if ($customerColumn === '') {
            return '';
        }

        $context = array(
            'customer_id' => (int) $customerId,
            'customer_column' => $customerColumn,
        );
        $caseOptions = function_exists('urlGetUserRecordLogFollowUpCaseOptions')
            ? urlGetUserRecordLogFollowUpCaseOptions($connect, $context)
            : array();
        $currentRoundNo = function_exists('urlGetUserRecordLogCurrentFollowUpRound')
            ? (int) urlGetUserRecordLogCurrentFollowUpRound($connect, $context)
            : 0;

        // Same source the old form used for its autocomplete; the choices are baked into the
        // snippet so the search does not need the old module's script to be loaded.
        $shortcutJson = '[]';
        if (defined('MESSAGE_SHORTCUTS') && $connect instanceof mysqli && function_exists('urlGetUserRecordLogMessageShortcutOptions')) {
            $shortcutOptions = array();
            foreach (urlGetUserRecordLogMessageShortcutOptions($connect) as $shortcutOption) {
                $shortcutOptions[] = array(
                    'id' => (int) (isset($shortcutOption['id']) ? $shortcutOption['id'] : 0),
                    'label' => (string) (isset($shortcutOption['label']) ? $shortcutOption['label'] : ''),
                    'message_html' => (string) (isset($shortcutOption['message_html']) ? $shortcutOption['message_html'] : ''),
                );
            }
            $shortcutJson = json_encode($shortcutOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        }

        $html = '<details class="ct-record-form" data-ct-record-form data-ct-shortcuts="' . customerTimelinePreviewEscape($shortcutJson) . '">';
        $html .= '<summary><span data-ct-record-form-title>Add a record</span></summary>';
        $html .= '<form method="post" action="" enctype="multipart/form-data" data-ct-record-fields autocomplete="off">';
        $html .= '<input type="hidden" name="customer_timeline_action" value="save_entry">';
        $html .= '<input type="hidden" name="record_id" value="0" data-ct-record-id>';
        $html .= '<input type="hidden" name="customer_follow_up_csrf" value="' . $csrf . '">';
        $html .= '<input type="hidden" name="existing_attachments" value="[]" data-ct-record-existing>';
        $html .= '<input type="hidden" name="message_shortcut_id" value="" data-ct-record-shortcut-id>';

        $html .= '<div class="ct-record-field"><label class="ct-record-label" for="ct-record-content">Content</label>';
        $html .= '<div class="ct-record-editor-tools"><button type="button" class="ct-editor-btn" data-ct-record-tool="bold" title="Bold"><strong>B</strong></button>'
            . '<button type="button" class="ct-editor-btn" data-ct-record-tool="italic" title="Italic"><em>I</em></button>'
            . '<button type="button" class="ct-editor-btn" data-ct-record-tool="underline" title="Underline"><u>U</u></button>'
            . '<button type="button" class="ct-editor-btn" data-ct-record-tool="insertUnorderedList" title="Bullet list">• List</button>'
            . '<button type="button" class="ct-editor-btn" data-ct-record-tool="insertOrderedList" title="Numbered list">1. List</button>'
            . '<button type="button" class="ct-editor-btn" data-ct-record-tool="removeFormat" title="Clear formatting">Clear</button></div>';
        $html .= '<div class="ct-record-editor" id="ct-record-content" data-ct-record-editor contenteditable="true" role="textbox" aria-multiline="true"></div>';
        $html .= '<textarea class="ct-record-content-hidden" data-ct-record-content name="content" hidden></textarea>';
        $html .= '<div class="ct-record-note">Paragraphs, bold text, emoji and bullet or numbered lists.</div></div>';

        $shortcutList = '';
        if ($shortcutJson !== '[]') {
            $shortcutList .= '<div class="ct-record-field"><label class="ct-record-label" for="ct-record-shortcut-search">Message shortcut</label>';
            $shortcutList .= '<input type="text" class="ct-record-input" id="ct-record-shortcut-search" data-ct-record-shortcut-search placeholder="Type to search a shortcut" autocomplete="off">';
            $shortcutList .= '<div class="ct-record-note">Picking one replaces the content with that saved message.</div></div>';
        }
        $html .= $shortcutList;

        // Which follow-up this entry belongs to, written into the entry text as a
        // "Follow-Up Round: N" line. The suggestions come from the rounds already open on
        // this customer's cases, plus one past the highest, because the usual next entry
        // continues the conversation rather than restating the current round.
        $roundSuggestions = array();
        foreach ($caseOptions as $caseOption) {
            if (!empty($caseOption['round'])) {
                $roundSuggestions[] = (int) $caseOption['round'];
            }
        }
        if ($currentRoundNo > 0) {
            $roundSuggestions[] = $currentRoundNo;
        }
        $roundSuggestions = array_values(array_unique(array_filter($roundSuggestions, function ($value) {
            return $value > 0;
        })));
        sort($roundSuggestions);
        $roundNext = !empty($roundSuggestions) ? (max($roundSuggestions) + 1) : 1;

        $html .= '<div class="ct-record-row">';
        $html .= '<div class="ct-record-field"><label class="ct-record-label" for="ct-record-next-date">Next follow-up date</label>';
        $html .= '<input type="date" class="ct-record-input" id="ct-record-next-date" name="next_follow_up_date" data-ct-record-next-date></div>';
        $html .= '<div class="ct-record-field"><label class="ct-record-label" for="ct-record-round">Follow-up round</label>';
        $html .= '<input type="number" min="1" step="1" class="ct-record-input" id="ct-record-round" name="follow_up_times" value="' . ($currentRoundNo > 0 ? (int) $currentRoundNo : '') . '" data-ct-record-round data-current-round="' . (int) $currentRoundNo . '">';
        $html .= '<div class="ct-record-note">The round on this customer\'s case. Lowering it moves the follow-up backwards and notifies the admins.</div></div>';
        $html .= '<div class="ct-record-field"><label class="ct-record-label" for="ct-record-day">Follow-up day</label>';
        $html .= '<input type="text" class="ct-record-input" id="ct-record-day" name="follow_up_day" data-ct-record-day></div>';
        $html .= '</div>';

        // This one is content, not scheduling: it says which follow-up the entry is about.
        // A datalist keeps it a free number while still offering the rounds already in play.
        $html .= '<div class="ct-record-field"><label class="ct-record-label" for="ct-record-entry-round">This entry is follow-up</label>';
        $html .= '<input type="number" min="1" step="1" class="ct-record-input" id="ct-record-entry-round" list="ct-record-entry-round-options" placeholder="' . $roundNext . '" data-ct-record-entry-round autocomplete="off">';
        $roundListHtml = '';
        foreach ($roundSuggestions as $roundSuggestion) {
            $roundListHtml .= '<option value="' . (int) $roundSuggestion . '"></option>';
        }
        $roundListHtml .= '<option value="' . $roundNext . '"></option>';
        $html .= '<datalist id="ct-record-entry-round-options">' . $roundListHtml . '</datalist>';
        $html .= '<div class="ct-record-note">Inserted into the text as <code>Follow-Up Round: N</code>. Type any number, or pick one already on this customer. Leave it empty if the entry is not about a follow-up.</div></div>';

        if (!empty($caseOptions)) {
            $optionsHtml = '<option value="0">Auto (use the open case, or start a new one)</option>';
            foreach ($caseOptions as $caseOption) {
                $optionsHtml .= '<option value="' . (int) $caseOption['id'] . '">' . customerTimelinePreviewEscape($caseOption['label']) . '</option>';
            }
            $html .= '<div class="ct-record-field"><label class="ct-record-label" for="ct-record-case">Follow-up case</label>';
            $html .= '<select class="ct-record-input" id="ct-record-case" name="follow_up_id" data-ct-record-case>' . $optionsHtml . '</select>';
            $html .= '<div class="ct-record-note">A next follow-up date set here also appears in the Follow Up List.</div></div>';
        }

        $html .= '<div class="ct-record-field"><label class="ct-record-label" for="ct-record-attachment">Attachments</label>';
        $html .= '<input type="file" class="ct-record-input" id="ct-record-attachment" name="attachment[]" accept=".png,.jpg,.jpeg,.webp,.pdf,application/pdf" multiple data-ct-record-files>';
        $html .= '<div class="ct-record-existing" data-ct-record-existing-links hidden></div>';
        $html .= '<div class="ct-record-note">Images or PDF, up to 10MB each. An edit keeps the files already on the entry unless you remove them.</div></div>';

        $html .= '<div class="ct-record-actions"><button type="submit" class="btn btn-sm btn-primary">Save record</button>';
        $html .= '<button type="button" class="btn btn-sm btn-outline-secondary" data-ct-record-cancel>Cancel</button>';
        $html .= '<span class="ct-record-status" data-ct-record-status role="status" aria-live="polite" hidden></span></div>';
        $html .= '</form></details>';

        return $html;
    }
}

if (!function_exists('customerTimelinePreviewRenderSummaryCard')) {
    /**
     * The customer Summary, lifted out of the old log module and pinned above the timeline.
     *
     * The summary is one row per customer (customer_record_summary) and is not owned by any
     * log entry, so it is shown on its own card rather than folded into a record. Reading
     * keeps the old fallbacks, so a customer whose text only ever existed on an old log row
     * still shows it. Editing keeps the old permission (the customer page edit right) and is
     * read-only for everybody except the people the hidden module made read-only.
     */
    function customerTimelinePreviewRenderSummaryCard($connect, $platform, $customerId, $csrf, $canManage)
    {
        $customerColumn = customerTimelinePreviewGetCustomerColumn($platform);
        if (!($connect instanceof mysqli) || $customerId <= 0 || $customerColumn === '') {
            return '';
        }

        $tableName = defined('USER_RECORD_LOG') ? (string) USER_RECORD_LOG : 'user_record_log';
        $context = array('customer_id' => (int) $customerId, 'customer_column' => $customerColumn);
        $summary = function_exists('urlGetCustomerSummary')
            ? trim((string) urlGetCustomerSummary($connect, $tableName, $context))
            : '';
        $summaryPlain = function_exists('urlGetUserRecordLogContentPlainText')
            ? trim((string) urlGetUserRecordLogContentPlainText($summary))
            : trim(strip_tags($summary));

        $summaryId = 'ct-summary-' . $customerColumn . '-' . (int) $customerId;
        $html = '<div class="ct-summary" data-ct-summary id="' . customerTimelinePreviewEscape($summaryId) . '" data-ct-csrf="' . $csrf . '" aria-labelledby="' . customerTimelinePreviewEscape($summaryId) . '-title">';
        $html .= '<div class="ct-summary-head"><div class="ct-summary-title" id="' . customerTimelinePreviewEscape($summaryId) . '-title">Summary</div>';
        if ($canManage) {
            $html .= '<button type="button" class="btn btn-sm btn-rounded btn-outline-primary" data-ct-summary-edit>Edit Summary</button>';
        }
        $html .= '</div>';
        $html .= '<div class="ct-summary-body" data-ct-summary-view>';
        if ($summaryPlain !== '') {
            $html .= function_exists('urlRenderUserRecordLogContentHtml')
                ? urlRenderUserRecordLogContentHtml($summary)
                : nl2br(customerTimelinePreviewEscape($summary));
        } else {
            $html .= '<span class="ct-summary-empty">No summary yet.</span>';
        }
        $html .= '</div>';

        if ($canManage) {
            $html .= '<div class="ct-summary-edit" data-ct-summary-editor hidden>';
            $html .= '<div class="ct-record-editor-tools"><button type="button" class="ct-editor-btn" data-ct-summary-tool="bold"><strong>B</strong></button>'
                . '<button type="button" class="ct-editor-btn" data-ct-summary-tool="italic"><em>I</em></button>'
                . '<button type="button" class="ct-editor-btn" data-ct-summary-tool="underline"><u>U</u></button>'
                . '<button type="button" class="ct-editor-btn" data-ct-summary-tool="insertUnorderedList">• List</button>'
                . '<button type="button" class="ct-editor-btn" data-ct-summary-tool="insertOrderedList">1. List</button>'
                . '<button type="button" class="ct-editor-btn" data-ct-summary-tool="removeFormat">Clear</button></div>';
            $html .= '<div class="ct-record-editor" data-ct-summary-editor contenteditable="true" role="textbox" aria-multiline="true">'
                . (function_exists('urlRenderUserRecordLogContentHtml') ? urlRenderUserRecordLogContentHtml($summary) : '') . '</div>';
            $html .= '<div class="ct-summary-actions"><button type="button" class="btn btn-sm btn-primary" data-ct-summary-save>Save Summary</button>'
                . '<button type="button" class="btn btn-sm btn-outline-secondary" data-ct-summary-cancel>Cancel</button>'
                . '<span class="ct-record-status" data-ct-summary-status role="status" aria-live="polite" hidden></span></div>';
            $html .= '</div>';
        }
        $html .= '</div>';

        return $html;
    }
}

if (!function_exists('customerTimelinePreviewUploadEntryFiles')) {
    /**
     * Mirrors the old save's upload rules: png/jpg/jpeg/webp/pdf, 10MB, real MIME checked.
     * Returns the stored file names, or a message when one of them is refused.
     */
    function customerTimelinePreviewUploadEntryFiles($uploadDir)
    {
        if (empty($_FILES['attachment']) || !is_array($_FILES['attachment'])) {
            return array('files' => array(), 'error' => '');
        }

        $field = $_FILES['attachment'];
        $allowed = array('png', 'jpg', 'jpeg', 'webp', 'pdf');
        $mimeByExt = array(
            'png' => array('image/png'),
            'jpg' => array('image/jpeg'),
            'jpeg' => array('image/jpeg'),
            'webp' => array('image/webp'),
            'pdf' => array('application/pdf', 'application/x-pdf', 'application/octet-stream'),
        );
        $maxFileSize = 10 * 1024 * 1024;
        $entries = array();

        if (isset($field['name']) && is_array($field['name'])) {
            foreach ($field['name'] as $index => $name) {
                $entries[] = array(
                    'name' => (string) $name,
                    'tmp_name' => isset($field['tmp_name'][$index]) ? (string) $field['tmp_name'][$index] : '',
                    'size' => isset($field['size'][$index]) ? (int) $field['size'][$index] : 0,
                    'error' => isset($field['error'][$index]) ? (int) $field['error'][$index] : UPLOAD_ERR_NO_FILE,
                );
            }
        } else {
            $entries[] = array(
                'name' => isset($field['name']) ? (string) $field['name'] : '',
                'tmp_name' => isset($field['tmp_name']) ? (string) $field['tmp_name'] : '',
                'size' => isset($field['size']) ? (int) $field['size'] : 0,
                'error' => isset($field['error']) ? (int) $field['error'] : UPLOAD_ERR_NO_FILE,
            );
        }

        $stored = array();
        foreach ($entries as $entry) {
            if ((int) $entry['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ((int) $entry['error'] !== UPLOAD_ERR_OK) {
                return array('files' => $stored, 'error' => 'The attachment could not be uploaded.');
            }

            $ext = strtolower((string) pathinfo($entry['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed, true)) {
                return array('files' => $stored, 'error' => 'Attachments must be png, jpg, jpeg, webp or pdf.');
            }
            if ((int) $entry['size'] <= 0 || (int) $entry['size'] > $maxFileSize) {
                return array('files' => $stored, 'error' => 'Attachment size is invalid or over 10MB.');
            }
            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $detected = $finfo ? (string) finfo_file($finfo, $entry['tmp_name']) : '';
                if ($finfo) {
                    finfo_close($finfo);
                }
                if ($detected !== '' && !empty($mimeByExt[$ext]) && !in_array($detected, $mimeByExt[$ext], true)) {
                    return array('files' => $stored, 'error' => 'The attachment type does not match its file extension.');
                }
            }

            $newName = 'record_' . date('Ymd_His') . '_' . (defined('USER_ID') ? USER_ID : 0) . '_' . mt_rand(1000, 9999) . '.' . $ext;
            if (!move_uploaded_file($entry['tmp_name'], rtrim($uploadDir, '\\/') . DIRECTORY_SEPARATOR . $newName)) {
                return array('files' => $stored, 'error' => 'The attachment could not be saved.');
            }
            $stored[] = $newName;
        }

        return array('files' => $stored, 'error' => '');
    }
}

if (!function_exists('customerTimelinePreviewSaveRecord')) {
    /**
     * Add or edit one log entry from the timeline form.
     *
     * Writes the same columns the old form wrote, through the same follow-up sync, so an
     * entry created here is indistinguishable from one created in the module that used to
     * live above the timeline. An edit is only accepted inside the three-day window, and
     * only for an entry that belongs to the customer on screen.
     */
    function customerTimelinePreviewSaveRecord($connect, $platform, $customerId, $canManageRecords, &$ok, &$message)
    {
        $ok = false;
        if (!customerTimelinePreviewCanManageRecords($connect, $canManageRecords)) {
            $message = 'You do not have permission to change customer records.';
            return false;
        }

        $customerColumn = customerTimelinePreviewGetCustomerColumn($platform);
        $tableName = defined('USER_RECORD_LOG') ? (string) USER_RECORD_LOG : 'user_record_log';
        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', $tableName);
        if (!($connect instanceof mysqli) || $customerColumn === '' || $safeTable === '' || (int) $customerId <= 0) {
            $message = 'This record cannot be saved here.';
            return false;
        }

        $recordId = isset($_POST['record_id']) ? (int) $_POST['record_id'] : 0;
        $content = function_exists('urlNormalizeSubmittedUserRecordLogContent')
            ? urlNormalizeSubmittedUserRecordLogContent((string) (isset($_POST['content']) ? $_POST['content'] : ''))
            : trim((string) (isset($_POST['content']) ? $_POST['content'] : ''));
        $contentPlain = function_exists('urlGetUserRecordLogContentPlainText')
            ? urlGetUserRecordLogContentPlainText($content)
            : trim(strip_tags($content));
        if ($contentPlain === '') {
            $message = 'Content is required.';
            return false;
        }

        $nextFollowUpDate = trim((string) (isset($_POST['next_follow_up_date']) ? $_POST['next_follow_up_date'] : ''));
        if ($nextFollowUpDate !== '') {
            $nextFollowUpDate = function_exists('urlNormalizeUserRecordLogDateValue')
                ? urlNormalizeUserRecordLogDateValue($nextFollowUpDate)
                : $nextFollowUpDate;
            if ($nextFollowUpDate === '') {
                $message = 'Next Follow-Up Date is invalid.';
                return false;
            }
        }
        $followUpTimes = trim((string) (isset($_POST['follow_up_times']) ? $_POST['follow_up_times'] : ''));
        $followUpDay = trim((string) (isset($_POST['follow_up_day']) ? $_POST['follow_up_day'] : ''));
        $messageShortcutId = isset($_POST['message_shortcut_id']) ? (int) $_POST['message_shortcut_id'] : 0;
        $submittedFollowUpId = isset($_POST['follow_up_id']) ? (int) $_POST['follow_up_id'] : 0;
        $existingAttachments = array();
        if (isset($_POST['existing_attachments'])) {
            $decoded = json_decode((string) $_POST['existing_attachments'], true);
            if (is_array($decoded)) {
                $existingAttachments = function_exists('urlNormalizeUserRecordLogAttachmentList')
                    ? urlNormalizeUserRecordLogAttachmentList($decoded)
                    : array_filter($decoded);
            }
        }

        $uploadMeta = function_exists('urlEnsureUserRecordLogUploadDirectory') ? urlEnsureUserRecordLogUploadDirectory() : array('upload_dir' => '');
        $upload = customerTimelinePreviewUploadEntryFiles(isset($uploadMeta['upload_dir']) ? $uploadMeta['upload_dir'] : '');
        if (!empty($upload['error'])) {
            $message = $upload['error'];
            return false;
        }
        $attachments = array_merge($existingAttachments, isset($upload['files']) ? $upload['files'] : array());
        if (function_exists('urlNormalizeUserRecordLogAttachmentList')) {
            $attachments = urlNormalizeUserRecordLogAttachmentList($attachments);
        }
        $attachmentValue = function_exists('urlEncodeUserRecordLogAttachmentColumnValue')
            ? urlEncodeUserRecordLogAttachmentColumnValue($attachments)
            : json_encode($attachments);
        $attachmentSequenceValue = function_exists('urlEncodeUserRecordLogAttachmentList')
            ? urlEncodeUserRecordLogAttachmentList($attachments)
            : json_encode($attachments);

        $context = array(
            'customer_id' => (int) $customerId,
            'customer_column' => $customerColumn,
            'customer_only' => true,
        );
        $hasColumn = function ($column) use ($connect, $tableName) {
            return function_exists('urlUserRecordLogColumnExists') && urlUserRecordLogColumnExists($connect, $tableName, $column);
        };

        if ($recordId > 0) {
            $currentRst = mysqli_query($connect, "SELECT * FROM `" . $safeTable . "` WHERE `id`=" . $recordId . " AND `status`='A' LIMIT 1");
            $currentRow = $currentRst && mysqli_num_rows($currentRst) > 0 ? mysqli_fetch_assoc($currentRst) : array();
            if (empty($currentRow) || (int) (isset($currentRow[$customerColumn]) ? $currentRow[$customerColumn] : 0) !== (int) $customerId) {
                $message = 'This record does not belong to the displayed customer.';
                return false;
            }
            if (!customerTimelinePreviewCanEditRecord($currentRow)) {
                $message = 'This record can no longer be edited (more than 3 days).';
                return false;
            }

            $oldSummary = isset($currentRow['summary']) ? trim((string) $currentRow['summary']) : '';
            $summaryToWrite = $oldSummary;
            $set = array(
                "`content`='" . urlEsc($connect, $content) . "'",
                "`attachment`='" . urlEsc($connect, $attachmentValue) . "'",
            );
            if ($hasColumn('attachment_sequence')) {
                $set[] = "`attachment_sequence`='" . urlEsc($connect, $attachmentSequenceValue) . "'";
            }
            if ($hasColumn('message_shortcut_id')) {
                $set[] = "`message_shortcut_id`=" . ($messageShortcutId > 0 ? $messageShortcutId : 'NULL');
            }
            if ($hasColumn('follow_up_day')) {
                $set[] = "`follow_up_day`=" . ($followUpDay !== '' ? "'" . urlEsc($connect, $followUpDay) . "'" : 'NULL');
            }

            $sync = array();
            if ($nextFollowUpDate !== '' && function_exists('urlSyncUserRecordLogFollowUp')) {
                $sync = urlSyncUserRecordLogFollowUp($connect, $context, array(
                    'next_follow_up_date' => $nextFollowUpDate,
                    'follow_up_round' => $followUpTimes,
                    'message_shortcut_id' => $messageShortcutId,
                    'follow_up_id' => $submittedFollowUpId > 0
                        ? $submittedFollowUpId
                        : (int) (isset($currentRow['follow_up_id']) ? $currentRow['follow_up_id'] : 0),
                ));
                if (trim((string) (isset($sync['message']) ? $sync['message'] : '')) !== '') {
                    $message = (string) $sync['message'];
                    return false;
                }
            }
            if (!empty($sync['follow_up_id']) && $hasColumn('follow_up_id')) {
                $set[] = "`follow_up_id`=" . (int) $sync['follow_up_id'];
                if (!empty($sync['round_id']) && $hasColumn('follow_up_round_id')) {
                    $set[] = "`follow_up_round_id`=" . (int) $sync['round_id'];
                }
            }
            if ($hasColumn('next_follow_up_date')) {
                $set[] = "`next_follow_up_date`=" . ($nextFollowUpDate !== '' ? "'" . urlEsc($connect, $nextFollowUpDate) . "'" : 'NULL');
            }
            if ($hasColumn('follow_up_times')) {
                $set[] = "`follow_up_times`=" . ($followUpTimes !== '' ? "'" . urlEsc($connect, $followUpTimes) . "'" : 'NULL');
            }
            $set[] = "`updated_by`='" . urlEsc($connect, defined('USER_ID') ? USER_ID : '') . "'";
            $set[] = "`updated_at`=NOW()";

            if (!mysqli_query($connect, "UPDATE `" . $safeTable . "` SET " . implode(', ', $set) . " WHERE `id`=" . $recordId)) {
                $message = 'This record could not be saved.';
                return false;
            }

            // Keep the entry's own audit trail, which the timeline already renders as
            // "Record updates": an edit made here must not look like it never happened.
            if ($hasColumn('source_history') && function_exists('urlGetUserName')) {
                $history = customerTimelinePreviewDecodeHistory(isset($currentRow['source_history']) ? $currentRow['source_history'] : '');
                $changes = array();
                $oldContent = isset($currentRow['content']) ? (string) $currentRow['content'] : '';
                if ($oldContent !== $content) {
                    $oldText = function_exists('urlGetUserRecordLogContentPlainText') ? urlGetUserRecordLogContentPlainText($oldContent) : strip_tags($oldContent);
                    $newText = function_exists('urlGetUserRecordLogContentPlainText') ? urlGetUserRecordLogContentPlainText($content) : strip_tags($content);
                    $changes[] = array('field' => 'Content', 'from' => $oldText, 'to' => $newText);
                }
                $oldAttachments = function_exists('urlDecodeUserRecordLogAttachmentList')
                    ? urlDecodeUserRecordLogAttachmentList(isset($currentRow['attachment']) ? $currentRow['attachment'] : '')
                    : array();
                if ($oldAttachments !== $attachments) {
                    $changes[] = array(
                        'field' => 'Attachments',
                        'from' => implode(', ', $oldAttachments),
                        'to' => implode(', ', $attachments),
                    );
                }
                if (!empty($changes)) {
                    $history[] = array(
                        'time' => date('Y-m-d H:i:s'),
                        'by' => (string) (defined('USER_ID') ? USER_ID : ''),
                        'changes' => $changes,
                    );
                }
                mysqli_query($connect, "UPDATE `" . $safeTable . "` SET `source_history`='" . urlEsc($connect, json_encode($history)) . "' WHERE `id`=" . $recordId);
            }

            if (function_exists('audit_log')) {
                audit_log(array(
                    'log_act' => 'Edit',
                    'cdate' => isset($GLOBALS['cdate']) ? $GLOBALS['cdate'] : date('Y-m-d'),
                    'ctime' => isset($GLOBALS['ctime']) ? $GLOBALS['ctime'] : date('H:i:s'),
                    'uid' => defined('USER_ID') ? USER_ID : 0,
                    'cby' => defined('USER_ID') ? USER_ID : 0,
                    'query_rec' => 'UPDATE `' . $safeTable . "` WHERE `id`=" . $recordId,
                    'query_table' => $tableName,
                    'oldval' => isset($currentRow['content']) ? (string) $currentRow['content'] : '',
                    'changes' => $content,
                    'newval' => '',
                    'act_msg' => (defined('USER_NAME') ? USER_NAME : 'User') . ' edited Customer Activity entry #' . $recordId . ' [' . $customerColumn . ' : ' . (int) $customerId . ']',
                    'page' => 'Customer Activity Timeline',
                    'connect' => $connect,
                ));
            }

            $ok = true;
            $message = 'Record updated.';
            return true;
        }

        $insertColumns = array('`content`', '`attachment`', '`status`', '`created_by`', '`created_at`', '`updated_by`', '`updated_at`', '`' . $customerColumn . '`');
        $insertValues = array(
            "'" . urlEsc($connect, $content) . "'",
            "'" . urlEsc($connect, $attachmentValue) . "'",
            "'A'",
            "'" . urlEsc($connect, defined('USER_ID') ? USER_ID : '') . "'",
            'NOW()',
            "'" . urlEsc($connect, defined('USER_ID') ? USER_ID : '') . "'",
            'NOW()',
            (int) $customerId,
        );
        if ($hasColumn('attachment_sequence')) {
            $insertColumns[] = '`attachment_sequence`';
            $insertValues[] = "'" . urlEsc($connect, $attachmentSequenceValue) . "'";
        }
        if ($hasColumn('message_shortcut_id')) {
            $insertColumns[] = '`message_shortcut_id`';
            $insertValues[] = $messageShortcutId > 0 ? (string) $messageShortcutId : 'NULL';
        }
        if ($hasColumn('next_follow_up_date')) {
            $insertColumns[] = '`next_follow_up_date`';
            $insertValues[] = $nextFollowUpDate !== '' ? "'" . urlEsc($connect, $nextFollowUpDate) . "'" : 'NULL';
        }
        if ($hasColumn('follow_up_times')) {
            $insertColumns[] = '`follow_up_times`';
            $insertValues[] = $followUpTimes !== '' ? "'" . urlEsc($connect, $followUpTimes) . "'" : 'NULL';
        }
        if ($hasColumn('follow_up_day')) {
            $insertColumns[] = '`follow_up_day`';
            $insertValues[] = $followUpDay !== '' ? "'" . urlEsc($connect, $followUpDay) . "'" : 'NULL';
        }

        $sync = array();
        if ($nextFollowUpDate !== '' && function_exists('urlSyncUserRecordLogFollowUp')) {
            $sync = urlSyncUserRecordLogFollowUp($connect, $context, array(
                'next_follow_up_date' => $nextFollowUpDate,
                'follow_up_round' => $followUpTimes,
                'message_shortcut_id' => $messageShortcutId,
                'follow_up_id' => $submittedFollowUpId,
            ));
            if (trim((string) (isset($sync['message']) ? $sync['message'] : '')) !== '') {
                $message = (string) $sync['message'];
                return false;
            }
            if (!empty($sync['follow_up_id']) && $hasColumn('follow_up_id')) {
                $insertColumns[] = '`follow_up_id`';
                $insertValues[] = (int) $sync['follow_up_id'];
                if (!empty($sync['round_id']) && $hasColumn('follow_up_round_id')) {
                    $insertColumns[] = '`follow_up_round_id`';
                    $insertValues[] = (int) $sync['round_id'];
                }
            }
        }

        $sql = "INSERT INTO `" . $safeTable . "` (" . implode(', ', $insertColumns) . ") VALUES (" . implode(', ', $insertValues) . ")";
        if (!mysqli_query($connect, $sql)) {
            $message = 'This record could not be saved.';
            return false;
        }
        $newId = (int) mysqli_insert_id($connect);

        if (function_exists('audit_log')) {
            audit_log(array(
                'log_act' => 'Add',
                'cdate' => isset($GLOBALS['cdate']) ? $GLOBALS['cdate'] : date('Y-m-d'),
                'ctime' => isset($GLOBALS['ctime']) ? $GLOBALS['ctime'] : date('H:i:s'),
                'uid' => defined('USER_ID') ? USER_ID : 0,
                'cby' => defined('USER_ID') ? USER_ID : 0,
                'query_rec' => $sql,
                'query_table' => $tableName,
                'oldval' => '',
                'changes' => $content,
                'newval' => '',
                'act_msg' => (defined('USER_NAME') ? USER_NAME : 'User') . ' added Customer Activity entry #' . $newId . ' [' . $customerColumn . ' : ' . (int) $customerId . ']',
                'page' => 'Customer Activity Timeline',
                'connect' => $connect,
            ));
        }

        $ok = true;
        $message = 'Record added.';
        return true;
    }
}

if (!function_exists('customerTimelinePreviewDeleteRecord')) {
    /**
     * Delete one entry, but only when the delete is allowed to happen directly.
     *
     * The old module routed a delete through the approval queue whenever the user was not
     * allowed to delete outright. That queue belongs to the module page and is not wired
     * here, so this refuses and says why instead of quietly deleting something that was
     * supposed to wait for a supervisor.
     */
    function customerTimelinePreviewDeleteRecord($connect, $platform, $customerId, $canManageRecords, &$ok, &$message)
    {
        $ok = false;
        if (!customerTimelinePreviewCanManageRecords($connect, $canManageRecords)) {
            $message = 'You do not have permission to delete customer records.';
            return false;
        }

        $customerColumn = customerTimelinePreviewGetCustomerColumn($platform);
        $tableName = defined('USER_RECORD_LOG') ? (string) USER_RECORD_LOG : 'user_record_log';
        $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', $tableName);
        $recordId = isset($_POST['record_id']) ? (int) $_POST['record_id'] : 0;
        if (!($connect instanceof mysqli) || $safeTable === '' || $recordId <= 0 || $customerColumn === '') {
            $message = 'This record cannot be deleted here.';
            return false;
        }

        $rst = mysqli_query($connect, "SELECT * FROM `" . $safeTable . "` WHERE `id`=" . $recordId . " AND `status`='A' LIMIT 1");
        $row = $rst && mysqli_num_rows($rst) > 0 ? mysqli_fetch_assoc($rst) : array();
        if (empty($row) || (int) (isset($row[$customerColumn]) ? $row[$customerColumn] : 0) !== (int) $customerId) {
            $message = 'This record does not belong to the displayed customer.';
            return false;
        }

        if (function_exists('orderDeleteApprovalRequestDelete')) {
            $approvalResult = orderDeleteApprovalRequestDelete($connect, 'user_record_log', $recordId, 'User Record #' . $recordId, 'Customer Activity Timeline');
            if (empty($approvalResult['direct_delete'])) {
                $message = !empty($approvalResult['message'])
                    ? (string) $approvalResult['message']
                    : 'This delete needs supervisor approval. Open Users > User Record Log to send the request.';
                return false;
            }
        }

        if (!mysqli_query($connect, "UPDATE `" . $safeTable . "` SET `status`='D', `updated_by`='" . urlEsc($connect, defined('USER_ID') ? USER_ID : '') . "', `updated_at`=NOW() WHERE `id`=" . $recordId)) {
            $message = 'This record could not be deleted.';
            return false;
        }

        if (function_exists('audit_log')) {
            audit_log(array(
                'log_act' => 'Delete',
                'cdate' => isset($GLOBALS['cdate']) ? $GLOBALS['cdate'] : date('Y-m-d'),
                'ctime' => isset($GLOBALS['ctime']) ? $GLOBALS['ctime'] : date('H:i:s'),
                'uid' => defined('USER_ID') ? USER_ID : 0,
                'cby' => defined('USER_ID') ? USER_ID : 0,
                'query_rec' => "UPDATE `" . $safeTable . "` SET `status`='D' WHERE `id`=" . $recordId,
                'query_table' => $tableName,
                'oldval' => isset($row['content']) ? (string) $row['content'] : '',
                'changes' => '',
                'newval' => '',
                'act_msg' => (defined('USER_NAME') ? USER_NAME : 'User') . ' deleted Customer Activity entry #' . $recordId . ' [' . $customerColumn . ' : ' . (int) $customerId . ']',
                'page' => 'Customer Activity Timeline',
                'connect' => $connect,
            ));
        }

        $ok = true;
        $message = 'Record deleted.';
        return true;
    }
}

if (!function_exists('customerTimelinePreviewSaveSummary')) {
    function customerTimelinePreviewSaveSummary($connect, $platform, $customerId, $canManageRecords, &$ok, &$message)
    {
        $ok = false;
        if (!customerTimelinePreviewCanManageRecords($connect, $canManageRecords)) {
            $message = 'You do not have permission to edit the summary.';
            return false;
        }

        $customerColumn = customerTimelinePreviewGetCustomerColumn($platform);
        $tableName = defined('USER_RECORD_LOG') ? (string) USER_RECORD_LOG : 'user_record_log';
        if (!($connect instanceof mysqli) || $customerColumn === '' || (int) $customerId <= 0 || !function_exists('urlSaveCustomerSummary')) {
            $message = 'The summary cannot be saved here.';
            return false;
        }

        $context = array('customer_id' => (int) $customerId, 'customer_column' => $customerColumn);
        $summary = function_exists('urlNormalizeSubmittedUserRecordLogContent')
            ? urlNormalizeSubmittedUserRecordLogContent((string) (isset($_POST['summary']) ? $_POST['summary'] : ''))
            : trim((string) (isset($_POST['summary']) ? $_POST['summary'] : ''));
        if (function_exists('urlGetUserRecordLogContentPlainText') && urlGetUserRecordLogContentPlainText($summary) === '') {
            $summary = '';
        }

        $saveResult = urlSaveCustomerSummary($connect, $tableName, $context, $summary);
        if (empty($saveResult['ok']) && function_exists('urlSaveCustomerSummaryLegacy')) {
            $saveResult['ok'] = urlSaveCustomerSummaryLegacy($connect, $tableName, $context, $summary, $saveResult);
        }
        if (empty($saveResult['ok'])) {
            $message = 'The summary could not be saved.';
            return false;
        }

        if (function_exists('audit_log')) {
            audit_log(array(
                'log_act' => 'Edit',
                'cdate' => isset($GLOBALS['cdate']) ? $GLOBALS['cdate'] : date('Y-m-d'),
                'ctime' => isset($GLOBALS['ctime']) ? $GLOBALS['ctime'] : date('H:i:s'),
                'uid' => defined('USER_ID') ? USER_ID : 0,
                'cby' => defined('USER_ID') ? USER_ID : 0,
                'query_rec' => isset($saveResult['sql']) ? (string) $saveResult['sql'] : '',
                'query_table' => function_exists('urlGetCustomerSummaryTableName') ? urlGetCustomerSummaryTableName() : 'customer_record_summary',
                'oldval' => isset($saveResult['old']) ? (string) $saveResult['old'] : '',
                'changes' => $summary,
                'newval' => '',
                'act_msg' => (defined('USER_NAME') ? USER_NAME : 'User') . ' edited Customer Summary [' . $customerColumn . ' : ' . (int) $customerId . ']',
                'page' => 'Customer Activity Timeline',
                'connect' => $connect,
            ));
        }

        $ok = true;
        $message = 'Summary saved.';
        return true;
    }
}

if (!function_exists('customerTimelineHandleEntryPost')) {
    /**
     * Entry point for the timeline's own POSTs: add/edit an entry, delete one, save the
     * summary. Kept separate from the Follow-Up review handler so the two never have to
     * guess which one a request was meant for.
     */
    function customerTimelineHandleEntryPost($connect, $platform, $customerId, $returnUrl, $canManageRecords)
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['customer_timeline_action'])) {
            return false;
        }

        $action = trim((string) $_POST['customer_timeline_action']);
        if (!in_array($action, array('save_entry', 'delete_entry', 'save_customer_summary'), true)) {
            return false;
        }

        $isAjax = customerTimelinePreviewIsAjaxRequest();
        $csrf = isset($_POST['customer_follow_up_csrf']) ? (string) $_POST['customer_follow_up_csrf'] : '';
        $ok = false;
        $message = '';
        if (empty($_SESSION['customer_follow_up_csrf']) || !hash_equals((string) $_SESSION['customer_follow_up_csrf'], $csrf)) {
            $message = 'Your session expired. Refresh the page and try again.';
        } elseif ($action === 'save_entry') {
            customerTimelinePreviewSaveRecord($connect, $platform, $customerId, $canManageRecords, $ok, $message);
        } elseif ($action === 'delete_entry') {
            customerTimelinePreviewDeleteRecord($connect, $platform, $customerId, $canManageRecords, $ok, $message);
        } else {
            customerTimelinePreviewSaveSummary($connect, $platform, $customerId, $canManageRecords, $ok, $message);
        }

        $type = $ok ? 'success' : 'danger';
        if ($isAjax) {
            $fragments = null;
            if ($ok) {
                // $canManageRecords has to come back in here. Without it the rebuilt
                // fragment loses every control, so saving one entry would silently strip
                // the form and the summary edit button from the page that just used them.
                $fragments = customerTimelinePreviewBuildPageHtml($connect, $platform, $customerId, $canManageRecords);
            }
            // Same reason as the review handler: the page is already buffered by the time this
            // runs, so the buffer has to go or the JSON arrives behind a whole HTML document.
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=UTF-8');
            }
            echo json_encode(array(
                'success' => $ok,
                'type' => $type,
                'message' => $message,
                'timeline_html' => $fragments !== null && isset($fragments['timeline']) ? (string) $fragments['timeline'] : '',
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $_SESSION['customer_timeline_flash'] = array('type' => $type, 'message' => $message);
        $redirectUrl = $returnUrl . '#customer-activity-timeline';
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Location: ' . $redirectUrl);
        } else {
            echo '<script>location.replace(' . json_encode($redirectUrl) . ');</script>';
        }
        exit;
    }
}


if (!function_exists('customerTimelinePreviewRenderEntryScript')) {
    /**
     * Drives the three things the timeline now owns that used to live in the log module:
     * the Summary editor, the add/edit form and the per-entry delete.
     *
     * Every write posts the same way the approval forms do and swaps in the rebuilt
     * timeline, so the reader never gets bounced to the top of a customer page after
     * adding one line to a log that can be hundreds of entries long.
     */
    function customerTimelinePreviewRenderEntryScript($canManageRecords)
    {
        if (!$canManageRecords) {
            return '';
        }

        $js = <<<'JS'
(function () {
  "use strict";
  if (window.__ctEntryBound) { return; }
  window.__ctEntryBound = true;

  function q(root, sel) { return root ? root.querySelector(sel) : null; }
  function qa(root, sel) { return root ? Array.prototype.slice.call(root.querySelectorAll(sel)) : []; }
  function esc(value) { var d = document.createElement("div"); d.textContent = String(value == null ? "" : value); return d.innerHTML; }

  function timelineRoot() { return document.querySelector(".customer-timeline-preview"); }
  function timelineSlot() { return document.querySelector("[data-customer-timeline-events]") || timelineRoot(); }

  function flash(target, message, isError) {
    if (!target) { return; }
    target.hidden = false;
    target.classList.toggle("is-danger", !!isError);
    target.textContent = message;
  }

  function postToPage(form) {
    var data = new FormData(form);
    data.set("customer_timeline_ajax", "1");
    return fetch(window.location.href, {
      method: "POST",
      body: data,
      headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" },
      credentials: "same-origin"
    }).then(function (response) {
      return response.text().then(function (text) {
        var payload = {};
        if (text) {
          try { payload = JSON.parse(text); }
          catch (error) { throw new Error("Unexpected response from the server."); }
        }
        if (!response.ok && !payload.message) { throw new Error("This could not be saved right now."); }
        return payload;
      });
    });
  }

  function replaceTimeline(html) {
    var slot = timelineSlot();
    if (!slot || !html) { return false; }
    var anchor = slot.getBoundingClientRect().top;
    slot.innerHTML = html;
    var shift = slot.getBoundingClientRect().top - anchor;
    if (Math.abs(shift) > 1) { window.scrollBy(0, shift); }
    return true;
  }

  function execTool(editor, command) {
    if (!editor) { return; }
    editor.focus();
    try { document.execCommand("styleWithCSS", false, false); } catch (error) {}
    document.execCommand(command, false, null);
  }

  function syncEditor(editor, hidden) {
    if (editor && hidden) { hidden.value = editor.innerHTML; }
  }

  // ---------- Summary ----------
  document.addEventListener("click", function (event) {
    var editBtn = event.target.closest("[data-ct-summary-edit]");
    var cancelBtn = event.target.closest("[data-ct-summary-cancel]");
    var saveBtn = event.target.closest("[data-ct-summary-save]");
    var toolBtn = event.target.closest("[data-ct-summary-tool]");
    if (!editBtn && !cancelBtn && !saveBtn && !toolBtn) { return; }

    var card = event.target.closest("[data-ct-summary]");
    if (!card) { return; }
    var view = q(card, "[data-ct-summary-view]");
    var editor = q(card, "[data-ct-summary-editor]");
    var editorWrap = q(card, "[data-ct-summary-editor]");
    var editWrap = q(card, ".ct-summary-edit");
    var status = q(card, "[data-ct-summary-status]");

    if (toolBtn) {
      event.preventDefault();
      execTool(q(editWrap, "[contenteditable]"), toolBtn.getAttribute("data-ct-summary-tool"));
      return;
    }
    if (editBtn) {
      event.preventDefault();
      if (editWrap) { editWrap.hidden = false; }
      if (editBtn) { editBtn.hidden = true; }
      if (editor) { editor.focus(); }
      return;
    }
    if (cancelBtn) {
      event.preventDefault();
      if (editWrap) { editWrap.hidden = true; }
      var reopen = q(card, "[data-ct-summary-edit]");
      if (reopen) { reopen.hidden = false; }
      if (status) { status.hidden = true; }
      return;
    }
    if (saveBtn) {
      event.preventDefault();
      var body = new FormData();
      body.set("customer_timeline_action", "save_customer_summary");
      body.set("customer_follow_up_csrf", card.getAttribute("data-ct-csrf") || "");
      body.set("summary", editor ? editor.innerHTML : "");
      if (!card.getAttribute("data-ct-csrf")) {
        var csrfInput = q(card, "[name=customer_follow_up_csrf]");
        if (csrfInput) { body.set("customer_follow_up_csrf", csrfInput.value); }
      }
      saveBtn.disabled = true;
      fetch(window.location.href, {
        method: "POST",
        body: body,
        headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" },
        credentials: "same-origin"
      }).then(function (response) {
        return response.text().then(function (text) {
          var payload = {};
          if (text) { try { payload = JSON.parse(text); } catch (error) { throw new Error("Unexpected response from the server."); } }
          return payload;
        });
      }).then(function (payload) {
        saveBtn.disabled = false;
        if (payload.success && payload.timeline_html) { replaceTimeline(payload.timeline_html); return; }
        if (status) { flash(status, payload.message || "The summary could not be saved.", !payload.success); }
      }).catch(function (error) {
        saveBtn.disabled = false;
        if (status) { flash(status, error && error.message ? error.message : "The summary could not be saved.", true); }
      });
      return;
    }
  });

  // ---------- Add / edit one entry ----------
  var form = document.querySelector("[data-ct-record-form]");
  if (form) {
    var editor = q(form, "[data-ct-record-editor]");
    var hidden = q(form, "[data-ct-record-content]");
    var statusBox = q(form, "[data-ct-record-status]");
    var title = q(form, "[data-ct-record-form-title]");
    var recordId = q(form, "[data-ct-record-id]");
    var existing = q(form, "[data-ct-record-existing]");
    var existingLinks = q(form, "[data-ct-record-existing-links]");
    var shortcuts = [];
    try { shortcuts = JSON.parse(form.getAttribute("data-ct-shortcuts") || "[]"); } catch (error) { shortcuts = []; }

    function setExisting(list) {
      list = Array.isArray(list) ? list : [];
      if (existing) { existing.value = JSON.stringify(list.map(function (item) { return item.name || item; })); }
      if (!existingLinks) { return; }
      existingLinks.innerHTML = list.length
        ? list.map(function (item) {
            var name = item.name || item;
            var url = item.url || "";
            return '<span class="ct-record-existing-item">' + (url ? '<a href="' + esc(url) + '" target="_blank" rel="noopener">' + esc(name) + '</a>' : esc(name)) + '</span>';
          }).join("")
        : "";
      existingLinks.hidden = list.length === 0;
    }

    function resetForm() {
      if (recordId) { recordId.value = "0"; }
      if (editor) { editor.innerHTML = ""; }
      if (hidden) { hidden.value = ""; }
      var shortcutId = q(form, "[data-ct-record-shortcut-id]");
      if (shortcutId) { shortcutId.value = ""; }
      var nextDate = q(form, "[data-ct-record-next-date]");
      if (nextDate) { nextDate.value = ""; }
      var round = q(form, "[data-ct-record-round]");
      if (round) { round.value = round.getAttribute("data-current-round") || ""; }
      var day = q(form, "[data-ct-record-day]");
      if (day) { day.value = ""; }
      var caseSelect = q(form, "[data-ct-record-case]");
      if (caseSelect) { caseSelect.value = "0"; }
      var entryRound = q(form, "[data-ct-record-entry-round]");
      if (entryRound) { entryRound.value = ""; }
      var files = q(form, "[data-ct-record-files]");
      if (files) { files.value = ""; }
      var search = q(form, "[data-ct-record-shortcut-search]");
      if (search) { search.value = ""; }
      setExisting([]);
      if (title) { title.textContent = "Add a record"; }
      if (statusBox) { statusBox.hidden = true; }
    }

    function loadRecord(payload) {
      payload = payload || {};
      if (recordId) { recordId.value = String(payload.id || 0); }
      if (editor) { editor.innerHTML = payload.content || ""; }
      if (hidden) { hidden.value = payload.content || ""; }
      var shortcutId = q(form, "[data-ct-record-shortcut-id]");
      if (shortcutId) { shortcutId.value = String(payload.message_shortcut_id || ""); }
      var nextDate = q(form, "[data-ct-record-next-date]");
      if (nextDate) { nextDate.value = payload.next_follow_up_date || ""; }
      var round = q(form, "[data-ct-record-round]");
      if (round) { round.value = payload.follow_up_times || round.getAttribute("data-current-round") || ""; }
      var day = q(form, "[data-ct-record-day]");
      if (day) { day.value = payload.follow_up_day || ""; }
      var caseSelect = q(form, "[data-ct-record-case]");
      if (caseSelect) {
        var wanted = String(payload.follow_up_id || 0);
        caseSelect.value = Array.prototype.some.call(caseSelect.options, function (option) { return option.value === wanted; }) ? wanted : "0";
      }
      setExisting(payload.attachment_links || []);
      // Editing: read the round back out of the text so the box shows what is really there.
      var entryRound = q(form, "[data-ct-record-entry-round]");
      if (entryRound) {
        var existingRound = readRoundFromContent(payload.content || "");
        entryRound.value = existingRound > 0 ? existingRound : "";
      }
      if (title) { title.textContent = "Edit record #" + (payload.id || ""); }
    }

    // The round lives in the entry text, not in a column, so it is written and rewritten
    // there. Keeping it in the text means the reader can still edit that line by hand and
    // the saved value is whatever is left in the editor.
    var ROUND_LINE = /^(\s*)Follow-Up Round:\s*\d+\s*$/i;

    function readRoundFromContent(content) {
      var holder = document.createElement("div");
      holder.innerHTML = String(content || "");
      // Read block by block: adjacent <div>s carry no newline between them in textContent,
      // so splitting the whole thing on line breaks finds one line and no round at all.
      var blocks = Array.prototype.slice.call(holder.children);
      for (var i = 0; i < blocks.length; i++) {
        var match = (blocks[i].textContent || "").replace(/\u00a0/g, " ").match(/^\s*Follow-Up Round:\s*(\d+)\s*$/i);
        if (match) { return parseInt(match[1], 10) || 0; }
      }
      var lines = (holder.textContent || "").replace(/\u00a0/g, " ").split(/\r?\n/);
      for (var j = 0; j < lines.length; j++) {
        var loose = lines[j].match(/^\s*Follow-Up Round:\s*(\d+)\s*$/i);
        if (loose) { return parseInt(loose[1], 10) || 0; }
      }
      // Last case: a line typed straight into the editor and broken with <br>, where the
      // only text node holds everything up to the first break.
      var nodes = Array.prototype.slice.call(holder.childNodes);
      for (var k = 0; k < nodes.length; k++) {
        if (nodes[k].nodeType !== 3) { continue; }
        var typed = (nodes[k].nodeValue || "").replace(/\u00a0/g, " ").match(/^\s*Follow-Up Round:\s*(\d+)\s*$/i);
        if (typed) { return parseInt(typed[1], 10) || 0; }
      }
      return 0;
    }

    function stripRoundLine(content) {
      // Work on live nodes, not on the serialized string: a regex over innerHTML leaves
      // stray closing tags behind each time the round is rewritten, and the block wrapper
      // of the removed line is part of what has to go.
      var holder = document.createElement("div");
      holder.innerHTML = String(content || "");
      var blocks = Array.prototype.slice.call(holder.children);
      for (var i = 0; i < blocks.length; i++) {
        var text = (blocks[i].textContent || "").replace(/\u00a0/g, " ").trim();
        if (ROUND_LINE.test(text)) { holder.removeChild(blocks[i]); }
      }
      // A round line typed straight into the editor with no block around it sits in the
      // holder's own text nodes, so those are swept too before it gets re-added on top.
      var leftovers = Array.prototype.slice.call(holder.childNodes).filter(function (node) {
        return node.nodeType === 3 && ROUND_LINE.test((node.nodeValue || "").replace(/\u00a0/g, " ").trim());
      });
      for (var k = 0; k < leftovers.length; k++) { holder.removeChild(leftovers[k]); }
      return holder.innerHTML;
    }

    function applyRoundToContent(round) {
      if (!editor) { return; }
      var clean = stripRoundLine(editor.innerHTML);
      if (round > 0) {
        editor.innerHTML = "<div>Follow-Up Round: " + round + "</div>" + clean;
      } else {
        editor.innerHTML = clean;
      }
      syncEditor(editor, hidden);
    }

    form.addEventListener("click", function (event) {
      var tool = event.target.closest("[data-ct-record-tool]");
      if (tool) {
        event.preventDefault();
        execTool(editor, tool.getAttribute("data-ct-record-tool"));
        syncEditor(editor, hidden);
        return;
      }
      if (event.target.closest("[data-ct-record-cancel]")) {
        event.preventDefault();
        resetForm();
        form.open = false;
        return;
      }
    });

    var entryRoundInput = q(form, "[data-ct-record-entry-round]");
    if (entryRoundInput) {
      // Write on input, not on change: a number field only fires change on blur, and a
      // reader who types 3 then saves would otherwise store no round line at all.
      entryRoundInput.addEventListener("input", function () {
        applyRoundToContent(parseInt(entryRoundInput.value, 10) || 0);
      });
      entryRoundInput.addEventListener("change", function () {
        applyRoundToContent(parseInt(entryRoundInput.value, 10) || 0);
      });
    }

    var search = q(form, "[data-ct-record-shortcut-search]");
    if (search) {
      search.addEventListener("input", function () {
        // No dropdown: the old module relied on a shared autocomplete helper. A datalist-free
        // filter is enough here - pick from the matches by pressing Enter on the first one.
        search.setAttribute("data-match", "");
        var typed = search.value.trim().toLowerCase();
        if (!typed) { return; }
        for (var i = 0; i < shortcuts.length; i++) {
          if (String(shortcuts[i].label || "").toLowerCase().indexOf(typed) !== -1) {
            search.setAttribute("data-match", String(i));
            return;
          }
        }
      });
      search.addEventListener("keydown", function (event) {
        if (event.key !== "Enter") { return; }
        event.preventDefault();
        var index = parseInt(search.getAttribute("data-match"), 10);
        if (isNaN(index) || !shortcuts[index]) { return; }
        var option = shortcuts[index];
        var keptRound = entryRoundInput ? (parseInt(entryRoundInput.value, 10) || 0) : 0;
        if (editor) { editor.innerHTML = String(option.message_html || ""); }
        // Picking a shortcut replaces the whole body, which would take the round line with
        // it. Put the reader's round back on top instead of silently dropping it.
        if (keptRound > 0) { applyRoundToContent(keptRound); } else { syncEditor(editor, hidden); }
        var shortcutId = q(form, "[data-ct-record-shortcut-id]");
        if (shortcutId) { shortcutId.value = String(option.id || ""); }
      });
    }

    form.addEventListener("submit", function (event) {
      event.preventDefault();
      var content = editor ? editor.innerHTML : "";
      if (hidden) { hidden.value = content; }
      if (!String(content).replace(/<[^>]*>/g, "").trim()) {
        flash(statusBox, "Content is required.", true);
        if (editor) { editor.focus(); }
        return;
      }
      var submit = q(form, "button[type=submit]");
      if (submit) { submit.disabled = true; }
      postToPage(form).then(function (payload) {
        if (submit) { submit.disabled = false; }
        if (payload.success && payload.timeline_html) {
          replaceTimeline(payload.timeline_html);
          // The entry is already in the rebuilt timeline, so leaving the text in the editor
          // only invites a second copy being saved on the next click.
          resetForm();
          form.open = false;
          return;
        }
        flash(statusBox, payload.message || "The record could not be saved.", true);
      }).catch(function (error) {
        if (submit) { submit.disabled = false; }
        flash(statusBox, error && error.message ? error.message : "The record could not be saved.", true);
      });
    });

    window.__ctOpenRecordForm = function (payload) {
      resetForm();
      loadRecord(payload);
      form.open = true;
      if (form.scrollIntoView) { form.scrollIntoView({ block: "center", behavior: "smooth" }); }
      if (editor) { editor.focus(); }
    };
  }

  // ---------- Per-entry tools ----------
  document.addEventListener("click", function (event) {
    var editBtn = event.target.closest("[data-ct-record-edit]");
    if (editBtn) {
      event.preventDefault();
      var payload = {};
      try { payload = JSON.parse(editBtn.getAttribute("data-ct-record-payload") || "{}"); } catch (error) { payload = {}; }
      if (typeof window.__ctOpenRecordForm === "function") { window.__ctOpenRecordForm(payload); }
      return;
    }
    var delBtn = event.target.closest("[data-ct-record-delete]");
    if (!delBtn) { return; }
    event.preventDefault();
    var label = delBtn.getAttribute("data-ct-record-label") || "";
    if (!window.confirm("Delete this record" + (label ? ":\n\n" + label : "") + "\n\nThis cannot be undone.")) { return; }

    var body = new FormData();
    body.set("customer_timeline_action", "delete_entry");
    body.set("record_id", delBtn.getAttribute("data-ct-record-delete") || "0");
    // The record form carries the token as an input; the summary card carries it as an
    // attribute. Try both, never assume the form is on the page.
    var csrfInput = document.querySelector("[data-ct-record-fields] [name=customer_follow_up_csrf]");
    var csrfCard = document.querySelector("[data-ct-summary]");
    body.set("customer_follow_up_csrf", csrfInput ? csrfInput.value : (csrfCard ? (csrfCard.getAttribute("data-ct-csrf") || "") : ""));
    delBtn.disabled = true;
    fetch(window.location.href, {
      method: "POST",
      body: body,
      headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" },
      credentials: "same-origin"
    }).then(function (response) {
      return response.text().then(function (text) {
        var payload = {};
        if (text) { try { payload = JSON.parse(text); } catch (error) { throw new Error("Unexpected response from the server."); } }
        return payload;
      });
    }).then(function (payload) {
      if (payload.success && payload.timeline_html) { replaceTimeline(payload.timeline_html); return; }
      delBtn.disabled = false;
      window.alert(payload.message || "This record could not be deleted.");
    }).catch(function (error) {
      delBtn.disabled = false;
      window.alert(error && error.message ? error.message : "This record could not be deleted.");
    });
  });
})();
JS;

        return '<script>' . $js . '</script>';
    }
}

if (!function_exists('customerTimelinePreviewBuildPageHtml')) {
    /**
     * Builds the two customer-page fragments (Follow-Up workflow and activity timeline) and
     * returns them instead of printing, so the same code serves the first page load and the
     * in-place refresh after a review action.
     */
    function customerTimelinePreviewBuildPageHtml($connect, $platform, $customerId, $canManageRecords = false)
    {
        $platform = strtolower(trim((string) $platform));
        $customerId = (int) $customerId;
        $customerColumn = customerTimelinePreviewGetCustomerColumn($platform);
        if (!($connect instanceof mysqli)
            || $customerId <= 0
            || !defined('USER_RECORD_LOG')
            || $customerColumn === ''
        ) {
            return array('workflow' => '', 'timeline' => '');
        }

        // The timeline took over the old log module's job, so it carries the same two
        // pieces that used to sit above it: the customer Summary and the entry tools.
        // The page already resolved its own action, so the pin check is the only gate left.
        $canManageRecords = $canManageRecords && customerTimelinePreviewIsActionAllowed($connect);
        if (empty($_SESSION['customer_follow_up_csrf'])) {
            $_SESSION['customer_follow_up_csrf'] = bin2hex(random_bytes(32));
        }
        $entryCsrf = customerTimelinePreviewEscape((string) $_SESSION['customer_follow_up_csrf']);

        $noteRows = array();
        $events = array();
        $followUpRows = array();
        $caseIds = array();
        $caseMap = array();
        $canViewFollowUpModule = customerTimelinePreviewCanViewFollowUp($connect);
        $followUpPermissions = customerTimelinePreviewGetReviewPermissions($connect);
        // Follow-up work is shared: anybody who may view the module sees every case linked to
        // this customer, not only the ones assigned to them. Acting on a case is still gated
        // by its own assignee/approver checks.
        $canViewAllFollowUpRecords = $canViewFollowUpModule;
        if ($canViewFollowUpModule && function_exists('customerFollowUpFetchActiveCasesByCustomer')) {
            $followUpRows = customerFollowUpFetchActiveCasesByCustomer($connect, $platform, $customerId);
        }
        foreach ($followUpRows as $followUpRow) {
            $followUpId = (int) (isset($followUpRow['id']) ? $followUpRow['id'] : 0);
            if ($followUpId > 0) {
                $caseIds[] = $followUpId;
                $caseMap[$followUpId] = $followUpRow;
            }
        }

        $logTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) USER_RECORD_LOG);
        if (customerTimelinePreviewTableExists($connect, $logTable)
            && function_exists('urlUserRecordLogColumnExists')
            && urlUserRecordLogColumnExists($connect, $logTable, $customerColumn)
        ) {
            $where = "`status`='A' AND `" . $customerColumn . "`=" . $customerId . " AND (IFNULL(`content`,'')<>'' OR IFNULL(`attachment`,'')<>'')";
            if (urlUserRecordLogColumnExists($connect, $logTable, 'log_type')) {
                $where .= " AND (IFNULL(`log_type`,'')='' OR `log_type`<>'tag')";
            }
            $result = mysqli_query($connect, "SELECT * FROM `" . $logTable . "` WHERE " . $where . " ORDER BY GREATEST(IFNULL(`updated_at`,`created_at`),`created_at`) DESC, `id` DESC LIMIT 500");
            if ($result) {
                while ($row = mysqli_fetch_assoc($result)) {
                    $originalFollowUpId = (int) (isset($row['follow_up_id']) ? $row['follow_up_id'] : 0);
                    if (!customerTimelinePreviewCanIncludeFollowUpRecord($originalFollowUpId, $canViewAllFollowUpRecords, $caseMap)) {
                        // Do not downgrade a hidden Follow-Up mirror to a normal customer
                        // note; that would still expose its content and proof to unassigned users.
                        continue;
                    }
                    $followUpId = $originalFollowUpId;
                    $roundId = $followUpId > 0 ? (int) (isset($row['follow_up_round_id']) ? $row['follow_up_round_id'] : 0) : 0;
                    $row['_timeline_follow_up_id'] = $followUpId;
                    $row['_timeline_round_id'] = $roundId;
                    $row['_timeline_original_follow_up_id'] = $originalFollowUpId;
                    $noteRows[] = $row;
                }
            }
        }

        $roundMap = array();
        if (!empty($caseIds) && defined('CUSTOMER_FOLLOW_UP_ROUND')
            && customerTimelinePreviewTableExists($connect, CUSTOMER_FOLLOW_UP_ROUND)
            && function_exists('urlUserRecordLogColumnExists')
        ) {
            $safeRoundTable = preg_replace('/[^A-Za-z0-9_]/', '', (string) CUSTOMER_FOLLOW_UP_ROUND);
            if (urlUserRecordLogColumnExists($connect, $safeRoundTable, 'follow_up_id')) {
                $roundFields = array('`id`', '`follow_up_id`');
                foreach (array('round_no', 'attachment', 'status') as $optionalRoundField) {
                    if (urlUserRecordLogColumnExists($connect, $safeRoundTable, $optionalRoundField)) {
                        $roundFields[] = '`' . $optionalRoundField . '`';
                    }
                }
                $roundWhere = '`follow_up_id` IN (' . implode(',', array_map('intval', $caseIds)) . ')';
                if (urlUserRecordLogColumnExists($connect, $safeRoundTable, 'status')) {
                    $roundWhere .= " AND `status`='A'";
                }
                $roundResult = mysqli_query($connect, "SELECT " . implode(', ', $roundFields) . " FROM `" . $safeRoundTable . "` WHERE " . $roundWhere . " ORDER BY `id` DESC");
                if ($roundResult) {
                    while ($roundRow = mysqli_fetch_assoc($roundResult)) {
                        $roundMap[(int) $roundRow['id']] = $roundRow;
                    }
                }
            }
        }

        $actionRowsByRound = array();
        $actionsByRoundKey = array();
        if ($canViewFollowUpModule
            && defined('CUSTOMER_FOLLOW_UP_ACTION_LOG')
            && customerTimelinePreviewTableExists($connect, CUSTOMER_FOLLOW_UP_ACTION_LOG)
        ) {
            foreach ($followUpRows as $followUpRow) {
                $followUpId = (int) (isset($followUpRow['id']) ? $followUpRow['id'] : 0);
                if ($followUpId <= 0) {
                    continue;
                }
                foreach (customerTimelinePreviewActionRows($connect, $followUpId) as $actionRow) {
                    $roundId = (int) (isset($actionRow['round_id']) ? $actionRow['round_id'] : 0);
                    $key = $followUpId . ':' . $roundId;
                    $actionRow['round_no'] = isset($roundMap[$roundId]['round_no']) ? (int) $roundMap[$roundId]['round_no'] : 0;
                    $actionsByRoundKey[$key][] = $actionRow;
                    $actionRowsByRound[$key] = true;
                }
            }
        }

        // One exchange per round reads as a conversation; the status changes that belong to
        // the same round travel with it instead of each taking a separate entry. Rounds with
        // no submission (a reschedule-only round) keep their actions as plain entries because
        // there is no exchange to attach them to.
        foreach ($actionsByRoundKey as $key => $roundActions) {
            $submissionRow = array();
            $latestId = 0;
            foreach ($roundActions as $actionRow) {
                $actionType = strtolower(trim((string) (isset($actionRow['action_type']) ? $actionRow['action_type'] : '')));
                $actionId = (int) (isset($actionRow['id']) ? $actionRow['id'] : 0);
                if ($actionId > $latestId) {
                    $latestId = $actionId;
                }
                if (empty($submissionRow)
                    && in_array($actionType, array('submit_follow_up', 'resubmit_rejected_follow_up'), true)) {
                    $submissionRow = $actionRow;
                }
            }

            $keyParts = explode(':', (string) $key);
            $followUpId = (int) $keyParts[0];
            $roundId = isset($keyParts[1]) ? (int) $keyParts[1] : 0;
            $roundRow = $roundId > 0 && isset($roundMap[$roundId])
                ? $roundMap[$roundId]
                : (isset($caseMap[$followUpId]) ? $caseMap[$followUpId] : array());

            if (!empty($submissionRow)) {
                $submissionAt = trim((string) (isset($submissionRow['action_date']) ? $submissionRow['action_date'] : '') . ' ' . (isset($submissionRow['action_time']) ? $submissionRow['action_time'] : ''));
                $submissionRow['new_value_decoded'] = customerFollowUpDecodeActionLogPayload(isset($submissionRow['new_value']) ? $submissionRow['new_value'] : '');
                $events[] = array(
                    'kind' => 'conversation',
                    'case' => isset($caseMap[$followUpId]) ? $caseMap[$followUpId] : array(),
                    'round' => $roundRow,
                    'round_no' => (int) (isset($submissionRow['round_no']) ? $submissionRow['round_no'] : 0),
                    'submission' => $submissionRow,
                    'actions' => $roundActions,
                    'time' => $submissionAt,
                    'sort_id' => $latestId,
                );
                continue;
            }

            foreach ($roundActions as $actionRow) {
                $actionAt = trim((string) (isset($actionRow['action_date']) ? $actionRow['action_date'] : '') . ' ' . (isset($actionRow['action_time']) ? $actionRow['action_time'] : ''));
                $events[] = array(
                    'kind' => 'action',
                    'row' => $actionRow,
                    'time' => $actionAt,
                    'round_no' => (int) (isset($actionRow['round_no']) ? $actionRow['round_no'] : 0),
                    'follow_up_id' => $followUpId,
                    'sort_id' => (int) (isset($actionRow['id']) ? $actionRow['id'] : 0),
                );
            }
        }

        foreach ($noteRows as $row) {
            $followUpId = (int) (isset($row['_timeline_follow_up_id']) ? $row['_timeline_follow_up_id'] : 0);
            $roundId = (int) (isset($row['_timeline_round_id']) ? $row['_timeline_round_id'] : 0);
            $roundNo = isset($roundMap[$roundId]['round_no']) ? (int) $roundMap[$roundId]['round_no'] : 0;
            $hasActionEvents = $followUpId > 0 && isset($actionRowsByRound[$followUpId . ':' . $roundId]);
            $isRoundMirror = customerTimelinePreviewIsRoundMirror($row);

            if ($isRoundMirror && $hasActionEvents) {
                // Action rows are the authoritative event stream; this linked row is only
                // their readable-log mirror and must not render as a second copy.
                continue;
            }
            if ($isRoundMirror && $followUpId > 0) {
                $historyEvents = customerTimelinePreviewBuildHistoryEvents($row, isset($caseMap[$followUpId]) ? $caseMap[$followUpId] : array(), $roundNo, false);
                if (!empty($historyEvents)) {
                    foreach ($historyEvents as $historyEvent) {
                        $events[] = $historyEvent;
                    }
                    continue;
                }
            }

            $createdAt = trim((string) (isset($row['created_at']) ? $row['created_at'] : ''));
            $updatedAt = trim((string) (isset($row['updated_at']) ? $row['updated_at'] : ''));
            $timestamp = $updatedAt !== '' && $updatedAt > $createdAt ? $updatedAt : $createdAt;
            $sourceType = strtolower(trim((string) (isset($row['source_type']) ? $row['source_type'] : '')));
            if ($sourceType === 'campaign_follow_up_task') {
                $title = 'Campaign follow-up completed';
            } elseif ($followUpId > 0) {
                $title = 'Follow-Up note';
            } else {
                $title = 'Customer note';
            }
            $roundLabel = $followUpId > 0
                ? ('Case #' . $followUpId . ($roundNo > 0 ? ' · Round ' . $roundNo : ($roundId > 0 ? ' · Round record #' . $roundId : '')))
                : '';
            $events[] = array(
                'kind' => 'note',
                'row' => $row,
                'title' => $title,
                'round_label' => $roundLabel,
                'time' => $timestamp,
                'sort_id' => (int) (isset($row['id']) ? $row['id'] : 0),
            );
        }

        usort($events, function ($left, $right) {
            $timeOrder = strcmp((string) (isset($right['time']) ? $right['time'] : ''), (string) (isset($left['time']) ? $left['time'] : ''));
            if ($timeOrder !== 0) {
                return $timeOrder;
            }
            return (int) (isset($right['sort_id']) ? $right['sort_id'] : 0) - (int) (isset($left['sort_id']) ? $left['sort_id'] : 0);
        });
        $events = array_slice($events, 0, 100);
        $eventCount = count($events);
        $workflowHtml = '';
        if ($canViewFollowUpModule) {
            ob_start();
            customerTimelinePreviewRenderFollowUpWorkflow(
                $connect,
                $platform,
                $customerId,
                $followUpRows,
                $followUpPermissions
            );
            $workflowHtml = ob_get_clean();
        }
        ob_start();
        ?>
        <section class="customer-timeline-preview mt-4" id="customer-activity-timeline" aria-labelledby="customer-timeline-title">
            <style>
                .customer-timeline-preview { --ct-line:#d8e2e9; --ct-accent:#26749c; color:#273b49; }
                .customer-timeline-preview .ct-head { display:flex; justify-content:space-between; align-items:flex-end; gap:1rem; flex-wrap:wrap; padding:0 0 .8rem; margin-bottom:1rem; border-bottom:2px solid #294e63; }
                .customer-timeline-preview .ct-head h4 { margin:0; font-size:1.25rem; font-weight:700; color:#173b50; }
                .customer-timeline-preview .ct-intro { color:#607482; font-size:.9rem; margin:.35rem 0 0; max-width:58rem; }
                .customer-timeline-preview .ct-count { border:1px solid #d3e0e8; border-radius:999px; padding:.28rem .7rem; background:#f5f9fb; color:#405d70; font-size:.82rem; white-space:nowrap; }
                .customer-timeline-preview .ct-list { position:relative; padding-left:1.35rem; }
                .customer-timeline-preview .ct-list:before { content:""; position:absolute; left:.32rem; top:.35rem; bottom:.35rem; width:2px; background:var(--ct-line); }
                .customer-timeline-preview .ct-summary { margin:0 0 1rem; border:1px solid #cfdde6; border-left:5px solid #294e63; border-radius:.45rem; background:#f7fafc; padding:.85rem 1rem; }
                .customer-timeline-preview .ct-summary-head { display:flex; justify-content:space-between; align-items:center; gap:.6rem; flex-wrap:wrap; margin-bottom:.45rem; }
                .customer-timeline-preview .ct-summary-title { font-size:.78rem; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:#37617a; }
                .customer-timeline-preview .ct-summary-body { color:#1f3542; font-size:.93rem; line-height:1.6; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-summary-body p:last-child { margin-bottom:0; }
                .customer-timeline-preview .ct-summary-empty { color:#7b8d99; font-style:italic; }
                .customer-timeline-preview .ct-summary-edit { margin-top:.55rem; }
                .customer-timeline-preview .ct-summary-actions { display:flex; align-items:center; gap:.45rem; flex-wrap:wrap; margin-top:.5rem; }
                .customer-timeline-preview .ct-record-tools { display:flex; align-items:center; gap:.4rem; flex-wrap:wrap; margin-top:.6rem; padding-top:.5rem; border-top:1px dashed #e4ebf0; }
                .customer-timeline-preview .ct-record-tools-label { color:#6a7d89; font-size:.75rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; margin-right:.15rem; }
                .customer-timeline-preview .ct-record-btn { font-size:.78rem; padding:.16rem .55rem; }
                .customer-timeline-preview .ct-record-form { margin:0 0 1rem; border:1px solid #cfdde6; border-radius:.45rem; background:#fbfdfe; }
                .customer-timeline-preview .ct-record-form > summary { cursor:pointer; padding:.7rem .95rem; font-weight:750; color:#21475d; background:#eef5f9; border-radius:.45rem; list-style:none; }
                .customer-timeline-preview .ct-record-form > summary::-webkit-details-marker { display:none; }
                .customer-timeline-preview .ct-record-form > summary:after { content:"+"; float:right; font-weight:700; color:#3c6a85; }
                .customer-timeline-preview .ct-record-form[open] > summary { border-bottom:1px solid #dde8ef; border-radius:.45rem .45rem 0 0; }
                .customer-timeline-preview .ct-record-form[open] > summary:after { content:"−"; }
                .customer-timeline-preview .ct-record-form form { padding:.85rem .95rem 1rem; }
                .customer-timeline-preview .ct-record-field { margin-bottom:.8rem; }
                .customer-timeline-preview .ct-record-label { display:block; font-size:.8rem; font-weight:700; color:#41637a; margin-bottom:.28rem; }
                .customer-timeline-preview .ct-record-input { display:block; width:100%; max-width:100%; padding:.4rem .55rem; border:1px solid #c8d6df; border-radius:.3rem; font-size:.9rem; background:#fff; }
                .customer-timeline-preview .ct-record-note { color:#6d818e; font-size:.78rem; margin-top:.25rem; }
                .customer-timeline-preview .ct-record-row { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,12rem),1fr)); gap:.7rem; }
                .customer-timeline-preview .ct-record-editor { min-height:6rem; padding:.5rem .6rem; border:1px solid #c8d6df; border-radius:.3rem; background:#fff; font-size:.9rem; line-height:1.6; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-record-editor:focus { outline:2px solid #a9cbdd; outline-offset:1px; }
                .customer-timeline-preview .ct-record-editor p { margin:0 0 .6em; }
                .customer-timeline-preview .ct-record-editor-tools { display:flex; gap:.25rem; flex-wrap:wrap; margin-bottom:.3rem; }
                .customer-timeline-preview .ct-editor-btn { border:1px solid #cbdae3; border-radius:.25rem; background:#fff; color:#33566b; font-size:.78rem; padding:.14rem .45rem; line-height:1.4; }
                .customer-timeline-preview .ct-editor-btn:hover { background:#eef5f9; }
                .customer-timeline-preview .ct-record-existing { display:flex; gap:.4rem; flex-wrap:wrap; margin-top:.35rem; }
                .customer-timeline-preview .ct-record-existing-item { display:inline-flex; align-items:center; gap:.3rem; border:1px solid #cbdbe4; border-radius:.25rem; background:#fff; padding:.15rem .4rem; font-size:.8rem; color:#2d5c77; }
                .customer-timeline-preview .ct-record-actions { display:flex; align-items:center; gap:.45rem; flex-wrap:wrap; margin-top:.85rem; }
                .customer-timeline-preview .ct-record-status { font-size:.82rem; color:#2e693b; }
                .customer-timeline-preview .ct-record-status.is-danger { color:#a03f35; }
                .customer-timeline-preview .ct-event { position:relative; border:1px solid #dce5eb; border-radius:.45rem; background:#fff; padding:.9rem 1rem; margin:0 0 .7rem; box-shadow:0 1px 2px rgba(28,56,73,.04); }
                .customer-timeline-preview .ct-event-marker { position:absolute; left:-1.34rem; top:1.1rem; width:.62rem; height:.62rem; border:2px solid var(--ct-accent); border-radius:50%; background:#fff; }
                .customer-timeline-preview .ct-event-action .ct-event-marker { border-color:#a86a2c; }
                .customer-timeline-preview .ct-event-header { display:flex; justify-content:space-between; align-items:flex-start; gap:.75rem; flex-wrap:wrap; margin-bottom:.55rem; }
                .customer-timeline-preview .ct-event-heading { display:flex; align-items:center; flex-wrap:wrap; gap:.35rem .55rem; min-width:0; }
                .customer-timeline-preview .ct-event-heading h5 { margin:0; font-size:1rem; font-weight:700; color:#213f51; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-kind { color:#42697e; background:#eef5f8; border-radius:.2rem; padding:.12rem .38rem; font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.04em; }
                .customer-timeline-preview .ct-kind-action { color:#87521f; background:#fbf2e8; }
                .customer-timeline-preview .ct-context { color:#697e8a; font-size:.8rem; }
                .customer-timeline-preview .ct-review-state { display:inline-flex; border-radius:999px; padding:.18rem .55rem; font-size:.75rem; font-weight:750; background:#edf2f4; color:#465e6a; white-space:nowrap; }
                .customer-timeline-preview .ct-review-state-pending { background:#fff0d9; color:#87531d; }
                .customer-timeline-preview .ct-review-state-approved { background:#e6f3e9; color:#2e693b; }
                .customer-timeline-preview .ct-review-state-rejected,.customer-timeline-preview .ct-review-state-not-approved { background:#fbe9e7; color:#a03f35; }
                .customer-timeline-preview .ct-review-state-done,.customer-timeline-preview .ct-review-state-completed { background:#e9eff2; color:#40586a; }
                .customer-timeline-preview .ct-review-state-cancelled { background:#f2eeee; color:#6d5b5b; }
                .customer-timeline-preview .ct-review-state-rejected { background:#fbe9e7; color:#a03f35; }
                .customer-timeline-preview .ct-event-time { color:#536c7b; font-size:.83rem; font-variant-numeric:tabular-nums; white-space:nowrap; }
                .customer-timeline-preview .ct-event-meta { color:#6a7d89; font-size:.79rem; margin-top:.35rem; }
                .customer-timeline-preview .ct-event-summary,.customer-timeline-preview .ct-event-content { margin-top:.5rem; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-fields { margin:.1rem 0 0; display:grid; gap:.28rem; }
                .customer-timeline-preview .ct-field { display:grid; grid-template-columns:minmax(9.5rem,auto) 1fr; gap:.2rem .85rem; align-items:baseline; padding:.22rem 0; border-bottom:1px dashed #edf1f4; }
                .customer-timeline-preview .ct-field:last-child { border-bottom:0; }
                .customer-timeline-preview .ct-field dt { margin:0; color:#5b7285; font-size:.8rem; font-weight:600; white-space:nowrap; }
                .customer-timeline-preview .ct-field dd { margin:0; color:#1f3542; font-size:.9rem; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-message { margin-top:.7rem; border:1px solid #dde8ef; border-left:3px solid #26749c; border-radius:0 .3rem .3rem 0; background:#f7fafc; padding:.55rem .8rem; }
                .customer-timeline-preview .ct-message-label { color:#3d6580; font-size:.74rem; font-weight:700; text-transform:uppercase; letter-spacing:.05em; margin-bottom:.3rem; }
                .customer-timeline-preview .ct-message-body { color:#1f3542; font-size:.9rem; line-height:1.65; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-message-divider { border:0; border-top:1px dashed #c3d4df; margin:.55rem 0; }
                .customer-timeline-preview .ct-content-details { margin-top:.5rem; }
                .customer-timeline-preview .ct-content-details summary,.customer-timeline-preview .ct-revisions summary,.customer-timeline-preview .ct-message-change summary { cursor:pointer; color:#365c76; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-message-change { margin-top:.55rem; }
                .customer-timeline-preview .ct-change-list { margin-top:.55rem; padding:.55rem .7rem; border-left:3px solid #d5e5ed; background:#f7fafb; }
                .customer-timeline-preview .ct-change { margin:.16rem 0; font-size:.89rem; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-proof { display:flex; align-items:flex-start; gap:.55rem; flex-wrap:wrap; margin-top:.65rem; padding-top:.55rem; border-top:1px solid #edf1f3; }
                .customer-timeline-preview .ct-proof-label { color:#536c7b; font-size:.8rem; font-weight:700; }
                .customer-timeline-preview .ct-proof-links { display:flex; gap:.45rem; flex-wrap:wrap; }
                .customer-timeline-preview .ct-proof-link { display:inline-block; border:1px solid #cbdbe4; border-radius:.25rem; padding:.16rem .45rem; background:#fff; color:#285b78; font-size:.82rem; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-proof-image { display:flex; align-items:center; gap:.45rem; max-width:min(100%, 19rem); padding:.28rem .42rem; border:1px solid #cbdbe4; border-radius:.32rem; background:#fff; color:#285b78; text-align:left; cursor:zoom-in; }
                .customer-timeline-preview .ct-proof-image img { width:3.2rem; height:2.4rem; object-fit:cover; border-radius:.2rem; background:#edf2f4; }
                .customer-timeline-preview .ct-proof-image span { font-size:.8rem; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-message-snapshot { margin-top:.65rem; padding:.65rem .75rem; border:1px solid #dce7ec; border-radius:.35rem; background:#f8fbfc; }
                .customer-timeline-preview .ct-message-snapshot-title { font-size:.82rem; font-weight:750; color:#39596b; }
                .customer-timeline-preview .ct-message-snapshot-details,.customer-timeline-preview .ct-next-message { margin-top:.32rem; }
                .customer-timeline-preview .ct-message-snapshot-details summary,.customer-timeline-preview .ct-next-message summary { cursor:pointer; color:#285b78; font-size:.84rem; font-weight:700; }
                .customer-timeline-preview .ct-message-snapshot-body { max-height:24rem; overflow:auto; margin-top:.45rem; padding:.7rem; border-left:3px solid #9ebdcd; background:#fff; white-space:pre-wrap; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-message-snapshot-empty { margin-top:.35rem; color:#6a7d89; font-size:.84rem; }
                .customer-timeline-preview .ct-lightbox[hidden] { display:none; }
                .customer-timeline-preview .ct-lightbox { position:fixed; inset:0; z-index:10000; display:flex; align-items:center; justify-content:center; padding:1rem; background:rgba(9,20,27,.88); }
                .customer-timeline-preview .ct-lightbox-panel { position:relative; display:flex; flex-direction:column; align-items:center; max-width:96vw; max-height:96vh; }
                .customer-timeline-preview .ct-lightbox-panel img { display:block; max-width:92vw; max-height:86vh; object-fit:contain; background:#fff; }
                .customer-timeline-preview .ct-lightbox-caption { margin-top:.5rem; color:#fff; font-size:.9rem; text-align:center; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-lightbox-close { position:absolute; top:-.7rem; right:-.7rem; width:2.25rem; height:2.25rem; border:0; border-radius:50%; background:#fff; color:#173b50; font-size:1.35rem; font-weight:700; cursor:pointer; }
                .customer-timeline-preview .ct-conversation { border-left:3px solid #2f6f8f; }
                .customer-timeline-preview .ct-context-line { color:#5d7381; font-size:.8rem; margin-top:.3rem; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-bubble { margin-top:.7rem; padding:.6rem .75rem; border-radius:.45rem; }
                .customer-timeline-preview .ct-bubble-label { display:block; font-size:.72rem; font-weight:750; text-transform:uppercase; letter-spacing:.05em; margin-bottom:.28rem; }
                .customer-timeline-preview .ct-bubble-body { white-space:pre-wrap; overflow-wrap:anywhere; font-size:.93rem; line-height:1.55; }
                .customer-timeline-preview .ct-bubble-muted { color:#6a7d89; font-style:italic; }
                .customer-timeline-preview .ct-bubble-out { background:#eef6fb; border:1px solid #c6ddeb; }
                .customer-timeline-preview .ct-bubble-out .ct-bubble-label { color:#1c5b7d; }
                .customer-timeline-preview .ct-bubble-in { background:#eef8f1; border:1px solid #c3e0cb; }
                .customer-timeline-preview .ct-bubble-in .ct-bubble-label { color:#2b6640; }
                .customer-timeline-preview .ct-reviewer-note { margin-top:.6rem; padding:.55rem .7rem; border-left:3px solid #b8cfd9; background:#f7fafb; font-size:.88rem; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-reviewer-note-reject { border-left-color:#dda9a1; background:#fdf4f2; }
                .customer-timeline-preview .ct-bookkeeping { margin-top:.65rem; font-size:.84rem; }
                .customer-timeline-preview .ct-bookkeeping summary { cursor:pointer; color:#5b7382; font-weight:700; }
                .customer-timeline-preview .ct-bookkeeping-list { margin:.4rem 0 0; padding-left:1.2rem; color:#5b7382; }
                .customer-timeline-preview .ct-bookkeeping-list li { padding:.2rem 0; overflow-wrap:anywhere; }
                @media (max-width:575px) {
                    .customer-timeline-preview .ct-bubble { padding:.5rem .6rem; }
                    .customer-timeline-preview .ct-bubble-body { font-size:.9rem; }
                    /* The status badge and time must not be squeezed onto the title line. */
                    .customer-timeline-preview .ct-conversation .ct-event-heading { display:block; }
                    .customer-timeline-preview .ct-conversation .ct-event-heading h5 { margin:.2rem 0 .3rem; }
                    .customer-timeline-preview .ct-conversation .ct-review-state { margin-top:.1rem; }
                }
                .customer-timeline-preview .ct-revisions { margin-top:.65rem; font-size:.85rem; }
                .customer-timeline-preview .ct-revision-list { margin:.45rem 0 0; padding-left:1.4rem; }
                .customer-timeline-preview .ct-revision-list li { padding:.3rem 0 .3rem .1rem; border-top:1px solid #edf1f3; }
                .customer-timeline-preview .ct-revision-meta { color:#647986; font-size:.78rem; }
                .customer-timeline-preview .ct-revision-change { margin-top:.18rem; overflow-wrap:anywhere; }
                .customer-timeline-preview .ct-empty { border:1px dashed #cbd7df; border-radius:.45rem; padding:1rem; color:#657987; background:#fbfcfd; }
                @media (max-width:575px) {
                    .customer-timeline-preview .ct-event { padding:.75rem; }
                    .customer-timeline-preview .ct-event-header { display:block; }
                    .customer-timeline-preview .ct-event-time { display:block; margin-top:.35rem; white-space:normal; overflow-wrap:anywhere; }
                    .customer-timeline-preview .ct-list { padding-left:1.15rem; }
                    .customer-timeline-preview .ct-event-marker { left:-1.14rem; }
                    .customer-timeline-preview .ct-head { align-items:flex-start; }
                }
            </style>
            <div class="ct-head">
                <div>
                    <h4 id="customer-timeline-title">Customer Activity Timeline</h4>
                    <p class="ct-intro">Each submission, approval and rejection is a separate dated event with its own status. Open a message snapshot to read the full saved text, or select a proof thumbnail to enlarge it. Older submissions may not have a sent-message snapshot if it was not captured at the time.</p>
                </div>
                <span class="ct-count"><?php echo (int) $eventCount; ?> events</span>
            </div>
            <?php echo customerTimelinePreviewRenderSummaryCard($connect, $platform, $customerId, $entryCsrf, $canManageRecords); ?>
            <?php echo customerTimelinePreviewRenderRecordForm($connect, $platform, $customerId, $entryCsrf, $canManageRecords); ?>
            <?php if (empty($events)) { ?>
                <div class="ct-empty">No customer activity records were found.</div>
            <?php } else { ?>
                <div class="ct-list">
                    <?php foreach ($events as $event) {
                        if ($event['kind'] === 'conversation') {
                            echo customerTimelinePreviewRenderConversationCard(
                                $connect,
                                $event['case'],
                                $event['round'],
                                (int) $event['round_no'],
                                $event['submission'],
                                $event['actions'],
                                $roundMap
                            );
                        } elseif ($event['kind'] === 'action') {
                            echo customerTimelinePreviewRenderActionEvent($connect, $event['row'], (int) $event['round_no']);
                        } elseif ($event['kind'] === 'history') {
                            echo customerTimelinePreviewRenderHistoryEvent($connect, $event);
                        } else {
                            echo customerTimelinePreviewRenderNoteEvent(
                                $connect,
                                $event['row'],
                                $event['title'],
                                $event['time'],
                                $event['round_label']
                            );
                        }
                    } ?>
                </div>
                <?php if (count($events) >= 100) { ?><div class="ct-intro">Showing the latest 100 events.</div><?php } ?>
            <?php } ?>
            <?php echo customerTimelinePreviewRenderLightboxMarkup(); ?>
            <?php echo customerTimelinePreviewRenderEntryScript($canManageRecords); ?>
        </section>
        <?php
        $timelineHtml = ob_get_clean();
        return array('workflow' => $workflowHtml, 'timeline' => $timelineHtml);
    }
}

if (!function_exists('customerTimelineRenderCustomerPreview')) {
    function customerTimelineRenderCustomerPreview($connect, $platform, $customerId, $canManageRecords = false)
    {
        $fragments = customerTimelinePreviewBuildPageHtml($connect, $platform, $customerId, $canManageRecords);
        if (!empty($fragments['workflow'])) {
            echo '<div class="customer-timeline-workflow-slot" data-customer-timeline-workflow>' . $fragments['workflow'] . '</div>';
        }
        if (!empty($fragments['timeline'])) {
            echo '<div class="customer-timeline-events-slot" data-customer-timeline-events>' . $fragments['timeline'] . '</div>';
        }
    }
}

if (!function_exists('customerTimelineRenderCustomerInfoPreview')) {
    function customerTimelineRenderCustomerInfoPreview($connect, $customerId, $canManageRecords = false)
    {
        customerTimelineRenderCustomerPreview($connect, 'customer_info', $customerId, $canManageRecords);
    }
}
