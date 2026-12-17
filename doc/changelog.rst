2.5 (2026-12-17)
================

Fixes:

* Keycloak: A token whose expiry is not a finite number is now treated as
  expired, introspection must report "active" as true, and a refresh
  answered with HTTP 200 but with an error or without an access token is no
  longer taken as a valid grant. A token whose header is not a JSON object
  no longer raises a TypeError.
* Accepting a meeting request now sends the response only once the meeting
  is stored in the calendar. When storing fails, the organizer no longer
  receives an acceptance of a meeting the attendee does not have, and no
  unsent response is left behind in the outbox.
* writeMapiPropStream() now returns false when the stream cannot be resized
  or not all data was written, instead of committing the truncated data and
  reporting success.
* Removing an exception whose start falls on another day in UTC than in its
  time zone (e.g. just after midnight in Europe, in the evening in America,
  in the morning in New Zealand) no longer deletes the exception of the
  adjacent day instead of its own.
* Resources whose calendar the organizer cannot read and create items in
  (e.g. one that only shares free/busy information), or whose store cannot
  be opened, are no longer booked directly: they get the meeting request by
  mail and answer it themselves. Saving such a meeting used to fail with
  "Could not save message" in grommunio-web or was refused for lack of
  permission.
* Meeting responses now keep the all-day flag of the request. Replies to
  all-day meetings were exported as timed iCalendar events, and when the
  request carried no time zone, the organizer's copy of an acceptance could
  lose an occurrence of the series.
* Times around a DST change are now converted correctly: an occurrence late
  in the evening before the change stays on its own day, a local time
  skipped at the start of DST (e.g. 00:30 in America/Havana) is moved
  forward like Outlook does instead of back to the previous day, and DST
  rules that switch at 23:59:59.999 (America/Santiago) are taken into
  account.
* The recurrence pattern text of a series that ends on a date now names its
  end date instead of the day of the first occurrence.
* Completing an occurrence of a recurring task now leaves an ordinary
  completed task instead of a second recurring one, the next occurrence no
  longer keeps the flag status of the completed one, and a task without a
  start date keeps having none. Saving a recurring task that has neither
  start nor due date no longer moves it on to its next occurrence.
  Completing or deleting an occurrence of a task without PidLidReminderSet
  no longer emits an "Undefined array key" warning.
* Saving the recurrence of a task no longer sets its reminder time, start
  and due date to the start of the series; it is saved without the parts
  that only appointments have and with the recurring task icon.
* Deleting an occurrence of a recurring task now moves the task on to its
  next occurrence and also creates that occurrence as a task of its own.
  deleteOccurrence() no longer needs the caller to flag the action as an
  occurrence deletion; grommunio-web 5.3 relies on this when only one
  occurrence is deleted.
* Regenerating tasks count the next due date from the local day of
  completion that the client sends (grommunio-web 5.3 does) instead of the
  day in the server's time zone; without it, the UTC day is used.
* Regenerating tasks that end after a number of occurrences now end after
  that number. Weekly regenerating tasks take their interval in weeks, as
  grommunio-web 5.3 passes it, and store it in minutes; such tasks stored by
  other clients are no longer rejected as broken. Weekly regenerating tasks
  saved through grommunio-sync with version 2.4 or older hold the interval
  in weeks and now show an interval below one week; set their recurrence
  again.
* Monthly and yearly tasks that regenerate after completion no longer get
  occurrence dates a few days off, yearly ones now respect their interval,
  and expanding such a series without a limit no longer runs endlessly.
* Meeting updates are now numbered above the sequence number of the meeting,
  so attendees no longer take an update for outdated after the meeting was
  changed through CalDAV or another client that only raises the sequence
  number.
* Cancellations now have a subject that starts with "Canceled:", both when
  a meeting or an occurrence is canceled (doCancelInvitation(), as used by
  grommunio-web and grommunio-sync) and when attendees are removed from a
  meeting or an occurrence; the prefix was dropped before. Any other subject
  prefix passed to sendMeetingRequest() is applied now as well.
* The HTML text of meeting requests, forwarded meeting requests and
  responses sent from grommunio-web or grommunio-sync is now marked as UTF-8
  and no longer comes out garbled when the calendar item had another code
  page.
* A meeting forwarded to its organizer no longer makes the organizer an
  attendee of their own meeting.
* Recurrence data that is cut short or announces more exceptions than it
  carries no longer aborts with a TypeError or emits PHP warnings; the
  exceptions read up to that point are kept.
* Saving a series that ends after a very large number of occurrences no
  longer runs for minutes. Yearly series with an interval above 99 years are
  now rejected when saved and skipped as broken when read, like monthly ones
  above 99 months, instead of slowing down saving and every calendar view.
* Changing one occurrence of a meeting series that has no owner appointment
  ID (e.g. created through EWS or iCalendar) no longer emits an "Undefined
  array key" warning, and the update is no longer sent with an owner
  appointment ID of 0.
* PHP 8.5 deprecation warnings from the Keycloak client and from
  recurrences have been resolved.

Enhancements:

* Meeting forward notifications now carry the new attendees in
  PidLidForwardNotificationRecipients in the layout Exchange uses, so
  Exchange understands them. Notifications from Exchange, and those that
  gromox newer than 3.14 sends when an attendee forwards a meeting in
  Outlook, are processed as well. Bcc recipients are listed with their type,
  as Exchange does, and not added to the meeting. Notifications sent by
  version 2.4 are no longer processed.
* Added the PR_ATTACH_FLAGS value constants attInvisibleInHtml,
  attInvisibleInRtf and attRenderedInBody; needed by grommunio-web 5.3.
* A weekly regenerating task without weekdays now reports the weekday of its
  start (calcRegenValues()), which grommunio-web 5.3 shows in the recurrence
  dialog.
* Recurrences with many exceptions are read much faster and with less
  memory, e.g. in 5 ms instead of 1.2 s with 200000 deleted occurrences.
* Meeting forward notifications to many addresses are processed much faster.
* Saving a series is faster when its exceptions have long subjects or
  locations.
* Added helpers packForwardNotificationRecipients() and
  unpackForwardNotificationRecipients().
* Added API documentation for the new helpers and for completing and
  deleting occurrences of recurring tasks.
* The tests now run in CI and cover the meeting workflow on a mailbox in
  memory; static analysis targets PHP 8.2.

2.4 (2026-10-10)
================

Fixes:

* Yearly series no longer turn into series every 12 (then 144) years after
  repeated expansion or after adding an exception.
* Monthly and yearly occurrences no longer drift on servers west of UTC, and
  days near the server's DST changes are no longer off by one.
* Timezones whose DST transition is not on a Sunday (e.g. Asia/Jerusalem,
  Africa/Cairo, America/Santiago) are now handled correctly; transition
  weekdays are read and written in full.
* The DST boundaries are cached per timezone instead of per year only.
* A deleted occurrence is no longer reported as a regular one right after
  being deleted, and the reminder of a new exception is now stored in the
  recurrence blob.
* Series with an interval of 0 are rejected instead of raising
  DivisionByZeroError.
* The recurrence pattern text for yearly series now states the interval in
  years.
* Recurrence no longer fails with an undefined pgettext() when loaded without
  bootstrap.php (grommunio-sync).
* A float-to-int deprecation warning when saving recurrences with seconds in
  the start time has been resolved.
* Meeting responses to an occurrence now name the right day in the GlobalId
  on servers west of UTC.
* PidLidStartRecurTime and related properties are no longer shifted by the
  server's UTC offset.
* Updates to a single occurrence now carry its original start time, so
  Outlook for Mac no longer reverts the change and creates a duplicate.
* Responding to a recurring request whose series is missing no longer opens
  the store root as the series.
* Resource booking no longer fails when the owner address is unknown or the
  resource store cannot be opened.
* Requests without update counter no longer emit "Undefined array key"
  warnings in the outdatedness check.
* Sending a meeting request with deleted attendees that lack PR_ENTRYID no
  longer aborts with a TypeError (seen with ActiveSync).
* Processing a cancellation for an occurrence already deleted by the attendee
  no longer aborts with a TypeError.
* Resending as self after a refused submit now drops the other user's SMTP
  addresses, so the second submit is no longer refused as well.
* Attendees (including the organizer and delegators) are no longer listed
  multiple times after accepting a request or opening an occurrence; already
  affected occurrences are cleaned up on their next update.
* Accepting a request is only treated as a delegate's action for actual
  delegates.
* Recurring tasks without a body can be completed again, the completion date
  no longer carries over to the next occurrence, and tasks regenerating after
  completion get their next occurrence.
* Invalid task recurrences no longer raise a TypeError.
* Task requests no longer operate on a missing or foreign embedded task.
* Free/busy lookups return false instead of the store root when the store has
  no free/busy entryids.
* MAPIException messages only get an error text appended for failing codes.

Enhancements:

* Added the TimezoneUtil class (taken over from grommunio-sync). Rules now
  come from gromox (mapi_ianatz_to_tzdef()) or the PHP timezone database
  instead of outdated tables, and DST transitions follow MS-OXOCAL.
* Added helpers to build PidLidAppointmentTimeZoneDefinition* blobs and to
  move all-day events between timezones.
* Added the TZDEFINITION flag constants.
* Meeting forward notifications are now processed: forwarded attendees are
  added to the organizer's meeting or occurrence.
* Forwarded meeting requests are now sent in the name of the organizer, as
  described in MS-OXOCAL, and a local organizer is notified.
* The test suite was migrated to PHPUnit 11.5.

2.3 (2026-09-24)
================

Fixes:

* Incorrect yearly recurrence periods after parsing and when
  calculating occurrences have been repaired.
* Broken recurrence data used to abort calendar processing, now it is skipped
  and logged.
* A delegate's meeting response was erroneously reported as the delegate, not
  the mailbox owner.
* Meeting responses will now have PidLidAttendeeCriticalChange set (and thus
  generate a DTSTAMP line when converted to iCal)
* No longer report a failure from the mail cleanup routine even when a meeting
  request is complete.
* Results from gmdate() are now compared as integers in recurrence month
  calculations.
* PidLidRecurrencePattern is now filled with grammatically correct
  translations.
* Keycloak token decoding was switched from base64 to base64url.
* Keycloak: On validation, tokens are checked for being active.
* Keycloak: On grant validations, refresh tokens are no longer validated.
* Keycloak: Avoid raising an undefined index warning when a public client
  without realm public key connects.
* readMapiPropStream() now returns an empty string when the stream cannot be
  opened.

Enhancements:

* Added helpers writeMapiPropStream(), propIsTooLarge(), readMapiProp() ,
  readMapiPropStream(), parseTimezoneDefinition(), getEffectiveTimezoneRule()
  getCalendarRestriction().
* Added getCodepageCharset() with iconv-verified charset names.
* Added proptag defines for PR_CONVERSATION_ID, PR_CONVERSATION_INDEX and
  PR_CONVERSATION_TOPIC.
* Restrictions are applied more efficiently (less runtime) within
  getCalendarItems().
* deleteRecurrence() turns a series back into a single item
* Categories are applied to the whole series now.
* The MeetingRequest class constructor can take an additional parameter to
  indicate that requests should be deleted when responding.
* For new recurrences, the first day of the week is now taken from the user's
  settings.
* mapi_strerror is now used for generic exception explanation strings.
* Added API documentation for the new helpers.

2.2 (2026-07-27)
================

Fixes:

* Calendar events occuring every n years are broken
* Meeting request processing of delegates opens wrong store
* PR_RECEIVED_BY_SMTP_ADDRESS tag is undefined
* MSGFLAG_UNSENT flag is set after sending a meeting request
* Remove recipients from a meeting request fails
* Task owner is empty
* Daystart is not available in a recurrence
* Shared calendar is unresolveable
* Canceling meeting request in a shared calendar fails
* Wrong GOID for uids longer than 64 chars

Enhancements:

* Cache gmtime() results in BaseRecurrence
* Cache DST boundaries and daysInMonth results
* Add hash index infrastructure for exception lookups
* Use hash-indexed lookups for exception methods
* Category handling for the attendee
* Set PR_HTML body message with fallback to PR_BODY
* RecurrenceException class
* mapi_linkmessages stub
* Delegate Wastebasket style constants

2.1 (2025-12-16)
================

Fixes:

* Correct PidLidAppointmentStateFlags value for meetings

Enhancements:

* HTML-based meetingTimeInfo
* ecRights* definitions


2.0 (2025-10-24)
================
* Correct logic bug in TaskRequest::isTaskRequestUpdated() that could
  cause soft-deleted task requests to be incorrectly processed when an
  associated task exists in the active folder
* Enhanced recurrence pattern validation with better error handling for 
  invalid nday values
* More robust address book entry comparison in compareABEntryIDs()
* Code quality improvements and stricter type safety throughout
* Performance optimizations through optimized function usage (str*)


1.7 (2025-09-26)
================
* Drop support for PHP <= 8.1
* Evaluate mapi_ab_openentry result before using it, preventing soft-crash
* Guard against bogus recurrence.{monthly,yearly}.nday values


1.6 (2025-02-19)
================
* Add PidTagWlinkSection/PR_WLINK_SECTION value definitions
* Util to convert restriction consts into strings
* Fix invitees disappearing from meetings with resources


1.5 (2025-01-23)
================
* Added defines for USER_PRIVILEGE bits exposed through
  PR_EC_ENABLED_FEATURES_L; needed by grommunio-web >= 3.9+git236 (gd301ef731)
* Fix invited participants disappearing from meetings when their tracking
  status is cleared.


1.4 (2024-10-08)
================

* Conditionally provide ``PR_EC_WEBAPP_PERSISTENT_SETTINGS_JSON``,
  ``PR_EC_RECIPIENT_HISTORY_JSON`` if they is not already made available from
  mapi.so
* Occurrence exceptions are treated as localtime
* Fix erroneous end time for never-ending recurrences
* Fix duplicate participants appearing in meeting objects
* Do not process meeting requests locate in the "Sent Items" folder


1.3 (2023-10-31)
================

* Add ``KeyCloak`` and ``Token`` classes


1.2 (2023-08-28)
================

* Rename CAL_DEFAULT to MAPI_CAL_DEFAULT
* Do not mark meeting requests as read
* Add freebusy permission bits to mapidefs
* Define MAPIException::setNotificationType()
