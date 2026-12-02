<?php

/*
 * SPDX-License-Identifier: AGPL-3.0-only
 * SPDX-FileCopyrightText: Copyright 2005-2016 Zarafa Deutschland GmbH
 * SPDX-FileCopyrightText: Copyright 2020-2026 grommunio GmbH
 */

class TaskRecurrence extends BaseRecurrence {
	/**
	 * Timezone info which is always false for task.
	 *
	 * @var false
	 */
	public $tz = false;

	private $action;

	public function __construct(mixed $store, mixed $message) {
		$this->store = $store;
		$this->message = $message;

		$properties = [];
		$properties["entryid"] = PR_ENTRYID;
		$properties["parent_entryid"] = PR_PARENT_ENTRYID;
		$properties["icon_index"] = PR_ICON_INDEX;
		$properties["message_class"] = PR_MESSAGE_CLASS;
		$properties["message_flags"] = PR_MESSAGE_FLAGS;
		$properties["subject"] = PR_SUBJECT;
		$properties["importance"] = PR_IMPORTANCE;
		$properties["sensitivity"] = PR_SENSITIVITY;
		$properties["last_modification_time"] = PR_LAST_MODIFICATION_TIME;
		$properties["status"] = "PT_LONG:PSETID_Task:" . PidLidTaskStatus;
		$properties["percent_complete"] = "PT_DOUBLE:PSETID_Task:" . PidLidPercentComplete;
		$properties["startdate"] = "PT_SYSTIME:PSETID_Task:" . PidLidTaskStartDate;
		$properties["duedate"] = "PT_SYSTIME:PSETID_Task:" . PidLidTaskDueDate;
		$properties["reset_reminder"] = "PT_BOOLEAN:PSETID_Task:0x8107";
		$properties["dead_occurrence"] = "PT_BOOLEAN:PSETID_Task:0x8109";
		$properties["task_version"] = "PT_LONG:PSETID_Task:0x8112"; // updatecount
		$properties["date_completed"] = "PT_SYSTIME:PSETID_Task:" . PidLidTaskDateCompleted;
		$properties["actualwork"] = "PT_LONG:PSETID_Task:" . PidLidTaskActualEffort;
		$properties["totalwork"] = "PT_LONG:PSETID_Task:" . PidLidTaskEstimatedEffort;
		$properties["recurring_data"] = "PT_BINARY:PSETID_Task:" . PidLidTaskRecurrence;
		$properties["complete"] = "PT_BOOLEAN:PSETID_Task:" . PidLidTaskComplete;
		$properties["task_f_creator"] = "PT_BOOLEAN:PSETID_Task:0x811e";
		$properties["owner"] = "PT_STRING8:PSETID_Task:" . PidLidTaskOwner;
		$properties["recurring"] = "PT_BOOLEAN:PSETID_Task:" . PidLidTaskFRecurring;
		$properties["reminder_minutes"] = "PT_LONG:PSETID_Common:" . PidLidReminderDelta;
		$properties["reminder_time"] = "PT_SYSTIME:PSETID_Common:" . PidLidReminderTime;
		$properties["reminder"] = "PT_BOOLEAN:PSETID_Common:" . PidLidReminderSet;
		$properties["private"] = "PT_BOOLEAN:PSETID_Common:" . PidLidPrivate;
		$properties["contacts"] = "PT_MV_STRING8:PSETID_Common:0x853a";
		$properties["contacts_string"] = "PT_STRING8:PSETID_Common:0x8586";
		$properties["categories"] = "PT_MV_STRING8:PS_PUBLIC_STRINGS:Keywords";
		$properties["side_effects"] = "PT_LONG:PSETID_Common:" . PidLidSideEffects;
		$properties["commonstart"] = "PT_SYSTIME:PSETID_Common:" . PidLidCommonStart;
		$properties["commonend"] = "PT_SYSTIME:PSETID_Common:" . PidLidCommonEnd;
		$properties["commonassign"] = "PT_LONG:PSETID_Common:" . PidLidTaskMode;
		$properties["flagdueby"] = "PT_SYSTIME:PSETID_Common:" . PidLidReminderSignalTime;
		$properties["meetingrecurring"] = "PT_BOOLEAN:PSETID_Meeting:" . PidLidIsRecurring;

		$this->proptags = getPropIdsFromStrings($store, $properties);

		parent::__construct($store, $message);
	}

	/**
	 * Function which saves recurrence and also regenerates task if necessary.
	 *
	 * @param mixed $recur new recurrence properties
	 *
	 * @return array|bool of properties of regenerated task else false
	 */
	public function setRecurrence(mixed &$recur): array|bool {
		$this->recur = $recur;
		$this->action = &$recur;

		$this->recur["changed_occurrences"] ??= [];
		$this->recur["deleted_occurrences"] ??= [];
		$this->recur['startocc'] ??= 0;
		$this->recur['endocc'] ??= 0;

		// Save recurrence because we need proper startrecurrdate and endrecurrdate
		$this->saveRecurrence(true);

		// Update $this->recur with proper startrecurrdate and endrecurrdate updated after saving recurrence
		$msgProps = mapi_getprops($this->message, [$this->proptags['recurring_data']]);
		// saveRecurrence() writes nothing for an invalid recurrence
		if (!isset($msgProps[$this->proptags['recurring_data']])) {
			return false;
		}
		$recurring_data = $this->parseRecurrence($msgProps[$this->proptags['recurring_data']]);
		if ($recurring_data === null) {
			return false;
		}
		foreach ($recurring_data as $key => $value) {
			$this->recur[$key] = $value;
		}

		$this->setFirstOccurrence();

		// Let's see if next occurrence has to be generated
		return $this->moveToNextOccurrence();
	}

	/**
	 * Sets task object to first occurrence if startdate/duedate of task object is different from first occurrence.
	 */
	public function setFirstOccurrence(): void {
		// Check if it is already the first occurrence
		if ($this->action['start'] == $this->recur["start"]) {
			return;
		}
		$items = $this->getNextOccurrence();

		$props = [
			$this->proptags['startdate'] => $items[$this->proptags['startdate']],
			$this->proptags['commonstart'] => $items[$this->proptags['startdate']],
			$this->proptags['duedate'] => $items[$this->proptags['duedate']],
			$this->proptags['commonend'] => $items[$this->proptags['duedate']],
		];
		mapi_setprops($this->message, $props);
	}

	/**
	 * Function which creates new task as current occurrence and moves the
	 * existing task to next occurrence.
	 *
	 * @return array|bool properties of newly created task if moving to next occurrence succeeds
	 *                    false if that was last occurrence
	 */
	public function moveToNextOccurrence(): array|bool {
		$result = false;
		if (($this->action['complete'] ?? 0) == 1 ||
		    (isset($this->action['deleteOccurrence']) && $this->action['deleteOccurrence'])) {
			$nextOccurrence = $this->getNextOccurrence();
			$result = mapi_getprops($this->message, [PR_ENTRYID, PR_PARENT_ENTRYID, PR_STORE_ENTRYID]);

			$props = [];
			if (!empty($nextOccurrence)) {
				if (!isset($this->action['deleteOccurrence'])) {
					// Create current occurrence as separate task
					$result = $this->regenerateTask($this->action['complete']);
				}

				// Set reminder for next occurrence
				$this->setReminder($nextOccurrence);

				// Update properties for next occurrence
				$this->action['duedate'] = $props[$this->proptags['duedate']] = $nextOccurrence[$this->proptags['duedate']];
				$this->action['commonend'] = $props[$this->proptags['commonend']] = $nextOccurrence[$this->proptags['duedate']];

				// a task without a start date keeps having none
				if (isset($this->messageprops[$this->proptags['startdate']])) {
					$this->action['startdate'] = $props[$this->proptags['startdate']] = $nextOccurrence[$this->proptags['startdate']];
					$this->action['commonstart'] = $props[$this->proptags['commonstart']] = $nextOccurrence[$this->proptags['startdate']];
				}

				// If current task as been mark as 'Complete' then next occurrence should be incomplete.
				if (isset($this->action['complete']) && $this->action['complete'] == 1) {
					$this->action['status'] = $props[$this->proptags["status"]] = olTaskNotStarted;
					$this->action['complete'] = $props[$this->proptags["complete"]] = false;
					$this->action['percent_complete'] = $props[$this->proptags["percent_complete"]] = 0;
					// Fix recur object
					$this->recur['startocc'] = 0;
					$this->recur['endocc'] = 0;
					if (!empty($this->recur['regen']) && $this->recur['term'] == 0x22) {
						--$this->recur['numoccur'];
					}
					$this->saveRecurrence(true);
					$msgProps = mapi_getprops($this->message, [$this->proptags['task_version']]);
					$props[$this->proptags['task_version']] = ($msgProps[$this->proptags['task_version']] ?? 0) + 1;
				}

				$props[$this->proptags["dead_occurrence"]] = false;
				$props[PR_FLAG_STATUS] = 0;
			}
			else {
				if (isset($this->action['deleteOccurrence']) && $this->action['deleteOccurrence']) {
					return false;
				}

				// Didn't get next occurrence, probably this is the last one, so recurrence ends here
				$props[$this->proptags["dead_occurrence"]] = true;
				$props[$this->proptags["date_completed"]] = $this->action['date_completed'];
				$props[$this->proptags["task_f_creator"]] = true;

				// OL props
				$props[$this->proptags["side_effects"]] = 1296;
				$props[$this->proptags["icon_index"]] = 1280;
			}

			mapi_setprops($this->message, $props);
		}

		return $result;
	}

	/**
	 * Function which return properties of next occurrence.
	 *
	 * @return array|false|null startdate/enddate of next occurrence
	 */
	public function getNextOccurrence(): mixed {
		if ($this->recur && !empty($this->recur['regen']) && isset($this->action['date_completed'])) {
			return $this->getRegeneratedOccurrence((int) $this->action['date_completed']);
		}
		if ($this->recur) {
			// @TODO: fix start of range
			$start = $this->messageprops[$this->proptags["duedate"]] ?? $this->action['start'];
			$dayend = ($this->recur['term'] == 0x23) ? 0x7FFFFFFF : $this->dayStartOf($this->recur["end"]);

			// Fix recur object
			$this->recur['startocc'] = 0;
			$this->recur['endocc'] = 0;

			// Retrieve next occurrence
			$items = $this->getItems($start, $dayend, 1);

			return !empty($items) ? $items[0] : false;
		}

		return null;
	}

	/**
	 * Returns the next occurrence of a regenerating task. Like Outlook, the
	 * task is due the interval of the recurrence after the day it was
	 * completed, and starts as long before as the completed one did.
	 *
	 * @param int $completed time the task was completed
	 *
	 * @return array|false the start and due date of the next occurrence, false if the recurrence ended
	 */
	private function getRegeneratedOccurrence(int $completed): array|false {
		// the completion is an instant, the dates of a task are local days stored
		// as UTC midnight; only the client knows the local day of the user
		$completedDay = intdiv((int) ($this->action['completed_day'] ?? $completed), 86400) * 86400;
		$everyn = max(1, (int) ($this->recur['everyn'] ?? 1));
		$due = match ((int) $this->recur['type']) {
			// the interval of a daily recurrence is in minutes
			10 => $completedDay + max(1, intdiv($everyn, 1440)) * 86400,
			11 => $completedDay + $everyn * 604800, // week in seconds
			12 => self::addMonths($completedDay, $everyn),
			// the interval of a yearly recurrence is in years
			13 => self::addMonths($completedDay, $everyn * 12),
			default => false,
		};
		if ($due === false) {
			return false;
		}
		// a series ending after a number of occurrences counts down the
		// remaining ones, the end date computed from its start does not apply
		if ($this->recur['term'] == 0x22) {
			if ((int) ($this->recur['numoccur'] ?? 0) <= 1) {
				return false;
			}
		}
		elseif ($this->recur['term'] != 0x23 && $due > $this->dayStartOf((int) $this->recur['end'])) {
			return false;
		}

		$start = $due;
		if (isset($this->messageprops[$this->proptags['startdate']], $this->messageprops[$this->proptags['duedate']])) {
			$start = $due - max(0, $this->messageprops[$this->proptags['duedate']] - $this->messageprops[$this->proptags['startdate']]);
		}

		return [$this->proptags['startdate'] => $start, $this->proptags['duedate'] => $due];
	}

	/**
	 * Adds months to a day, the day of month is limited to the last day of the target month.
	 */
	private static function addMonths(int $day, int $months): int {
		$year = (int) gmdate('Y', $day);
		$month = (int) gmdate('n', $day) + $months;
		$lastDay = (int) gmdate('t', gmmktime(0, 0, 0, $month, 1, $year));

		return gmmktime(0, 0, 0, $month, min((int) gmdate('j', $day), $lastDay), $year);
	}

	/**
	 * Function which clones current occurrence and sets appropriate properties.
	 * The original recurring item is moved to next occurrence.
	 *
	 * @param bool $markComplete true if existing occurrence has to be marked complete
	 */
	public function regenerateTask(bool $markComplete): array {
		$taskItemProps = $this->getOccurrenceProps();

		$folder = mapi_msgstore_openentry($this->store, $taskItemProps[PR_PARENT_ENTRYID]);
		$newMessage = mapi_folder_createmessage($folder);

		$taskItemProps[$this->proptags["status"]] = $markComplete ? olTaskComplete : olTaskNotStarted;
		$taskItemProps[$this->proptags["complete"]] = $markComplete;
		$taskItemProps[$this->proptags["percent_complete"]] = $markComplete ? 1 : 0;

		// This occurrence has been marked as 'Complete' so disable reminder
		if ($markComplete) {
			$taskItemProps[$this->proptags["reset_reminder"]] = false;
			$taskItemProps[$this->proptags["reminder"]] = false;
			$taskItemProps[$this->proptags["date_completed"]] = $this->action["date_completed"];

			unset($this->action['date_completed']);
		}

		// Recurrence ends for this item
		$taskItemProps[$this->proptags["dead_occurrence"]] = true;
		$taskItemProps[$this->proptags["task_f_creator"]] = true;

		// OL props
		$taskItemProps[$this->proptags["side_effects"]] = 1296;
		$taskItemProps[$this->proptags["icon_index"]] = 1280;

		$this->copyRecipients($newMessage);
		$this->copyAttachments($newMessage);

		mapi_setprops($newMessage, $taskItemProps);
		mapi_savechanges($newMessage);

		// Update body of original message
		$this->prependBodySeparator();

		// We need these properties to notify client
		return mapi_getprops($newMessage, [PR_ENTRYID, PR_PARENT_ENTRYID, PR_STORE_ENTRYID]);
	}

	/**
	 * Properties of the current occurrence; the subject, importance and dates
	 * of the action replace those of the message.
	 */
	private function getOccurrenceProps(): array {
		// Get all properties
		$taskItemProps = mapi_getprops($this->message);
		// the copy of an occurrence is an ordinary task, not another recurrence master
		$taskItemProps[$this->proptags['recurring']] = false;
		$taskItemProps[$this->proptags['meetingrecurring']] = false;
		unset($taskItemProps[$this->proptags['recurring_data']]);

		if (isset($this->action["subject"])) {
			$taskItemProps[$this->proptags["subject"]] = $this->action["subject"];
		}
		if (isset($this->action["importance"])) {
			$taskItemProps[$this->proptags["importance"]] = $this->action["importance"];
		}
		if (isset($this->action["startdate"])) {
			$taskItemProps[$this->proptags["startdate"]] = $this->action["startdate"];
			$taskItemProps[$this->proptags["commonstart"]] = $this->action["startdate"];
		}
		if (isset($this->action["duedate"])) {
			$taskItemProps[$this->proptags["duedate"]] = $this->action["duedate"];
			$taskItemProps[$this->proptags["commonend"]] = $this->action["duedate"];
		}

		return $taskItemProps;
	}

	private function copyRecipients(mixed $newMessage): void {
		// Copy recipients
		$recipienttable = mapi_message_getrecipienttable($this->message);
		$recipients = mapi_table_queryallrows($recipienttable, [PR_ENTRYID, PR_DISPLAY_NAME, PR_EMAIL_ADDRESS, PR_RECIPIENT_ENTRYID, PR_RECIPIENT_TYPE, PR_SEND_INTERNET_ENCODING, PR_SEND_RICH_INFO, PR_RECIPIENT_DISPLAY_NAME, PR_ADDRTYPE, PR_DISPLAY_TYPE, PR_RECIPIENT_TRACKSTATUS, PR_RECIPIENT_TRACKSTATUS_TIME, PR_RECIPIENT_FLAGS, PR_ROWID]);

		$copy_to_recipientTable = mapi_message_getrecipienttable($newMessage);
		$copy_to_recipientRows = mapi_table_queryallrows($copy_to_recipientTable, [PR_ROWID]);
		foreach ($copy_to_recipientRows as $recipient) {
			mapi_message_modifyrecipients($newMessage, MODRECIP_REMOVE, [$recipient]);
		}
		mapi_message_modifyrecipients($newMessage, MODRECIP_ADD, $recipients);
	}

	private function copyAttachments(mixed $newMessage): void {
		// Copy attachments
		$attachmentTable = mapi_message_getattachmenttable($this->message);
		if ($attachmentTable) {
			$attachments = mapi_table_queryallrows($attachmentTable, [PR_ATTACH_NUM, PR_ATTACH_SIZE, PR_ATTACH_LONG_FILENAME, PR_ATTACHMENT_HIDDEN, PR_DISPLAY_NAME, PR_ATTACH_METHOD]);

			foreach ($attachments as $attach_props) {
				$attach_old = mapi_message_openattach($this->message, (int) $attach_props[PR_ATTACH_NUM]);
				$attach_newResourceMsg = mapi_message_createattach($newMessage);

				mapi_copyto($attach_old, [], [], $attach_newResourceMsg, 0);
				mapi_savechanges($attach_newResourceMsg);
			}
		}
	}

	/**
	 * Puts a separator line before the body of the recurring task, unless it has one.
	 */
	private function prependBodySeparator(): void {
		// A task without a body has no PR_BODY to open
		$msgbody = readMapiProp($this->message, PR_BODY, mapi_getprops($this->message, [PR_BODY])) ?? '';
		$msgbody = trim((string) $msgbody, "\0");
		$separator = "------------\r\n";

		if (!empty($msgbody) && strrpos($msgbody, $separator) === false) {
			$msgbody = $separator . $msgbody;
			writeMapiPropStream($this->message, PR_BODY, $msgbody);
		}
	}

	/**
	 * processOccurrenceItem, adds an item to a list of occurrences, but only if the
	 * resulting occurrence starts or ends in the interval <$start, $end>.
	 *
	 * @param array $items        reference to the array to be added to
	 * @param int   $start        start of timeframe in GMT TIME
	 * @param int   $end          end of timeframe in GMT TIME
	 * @param int   $basedate     (hour/sec/min assumed to be 00:00:00) in LOCAL TIME OF THE OCCURRENCE
	 * @param int   $startocc     start of occurrence since beginning of day in minutes
	 * @param int   $endocc       end of occurrence since beginning of day in minutes
	 * @param int   $tz           the timezone info for this occurrence ( applied to $basedate / $startocc / $endocc )
	 * @param bool  $reminderonly If TRUE, only add the item if the reminder is set
	 */
	public function processOccurrenceItem(array &$items, mixed $start, int $end, mixed $basedate, mixed $startocc, mixed $endocc, mixed $tz, mixed $reminderonly): ?false {
		if ($basedate > $start) {
			$newItem = [];
			$newItem[$this->proptags['startdate']] = $basedate;

			// If startdate and enddate are set on task, then slide enddate according to duration
			if (isset($this->messageprops[$this->proptags["startdate"]], $this->messageprops[$this->proptags["duedate"]])) {
				$newItem[$this->proptags['duedate']] = $newItem[$this->proptags['startdate']] + ($this->messageprops[$this->proptags["duedate"]] - $this->messageprops[$this->proptags["startdate"]]);
			}
			else {
				$newItem[$this->proptags['duedate']] = $newItem[$this->proptags['startdate']];
			}

			$items[] = $newItem;
		}

		return null;
	}

	/**
	 * Function which marks existing occurrence to 'Complete'.
	 *
	 * @param array $recur array action from client
	 *
	 * @return array|bool of properties of regenerated task else false
	 */
	public function markOccurrenceComplete(array &$recur): array|bool {
		// Fix timezone object
		$this->tz = false;
		$this->action = &$recur;
		$dead_occurrence = $this->messageprops[$this->proptags['dead_occurrence']] ?? false;

		if (!$dead_occurrence) {
			return $this->moveToNextOccurrence();
		}

		return false;
	}

	/**
	 * Function which sets reminder on recurring task after existing occurrence has been deleted or marked complete.
	 *
	 * @param mixed $nextOccurrence properties of next occurrence
	 */
	public function setReminder(mixed $nextOccurrence): void {
		$props = [];
		if (!empty($nextOccurrence)) {
			// Check if reminder is reset. Default is 'false'
			$reset_reminder = $this->messageprops[$this->proptags['reset_reminder']] ?? false;
			$reminder = $this->messageprops[$this->proptags['reminder']] ?? false;

			// Either reminder was already set OR reminder was set but was dismissed bty user
			if ($reminder || $reset_reminder) {
				// Reminder can be set at any time either before or after the duedate, so get duration between the reminder time and duedate
				$reminder_time = $this->messageprops[$this->proptags['reminder_time']] ?? 0;
				$reminder_difference = $this->messageprops[$this->proptags['duedate']] ?? 0;
				$reminder_difference = $reminder_difference - $reminder_time;

				// Apply duration to next calculated duedate
				$next_reminder_time = $nextOccurrence[$this->proptags['duedate']] - $reminder_difference;

				$props[$this->proptags['reminder_time']] = $next_reminder_time;
				$props[$this->proptags['flagdueby']] = $next_reminder_time;
				$this->action['reminder'] = $props[$this->proptags['reminder']] = true;
			}
		}
		else {
			// Didn't get next occurrence, probably this is the last occurrence
			$props[$this->proptags['reminder']] = false;
			$props[$this->proptags['reset_reminder']] = false;
		}

		if (!empty($props)) {
			mapi_setprops($this->message, $props);
		}
	}

	/**
	 * Deletes the current occurrence, advances the recurring task and creates
	 * its next occurrence as a standalone task.
	 */
	public function deleteOccurrence(array $action): array|bool {
		$this->tz = false;
		$this->action = $action;
		$this->action['deleteOccurrence'] = true;
		$result = $this->moveToNextOccurrence();
		if ($result) {
			// The recurring task now represents the next occurrence. Keep a
			// standalone copy of that occurrence in the task folder as well.
			$result = $this->regenerateTask(false);
		}

		mapi_savechanges($this->message);

		return $result;
	}
}
