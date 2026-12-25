# Suite-reservations-for-Bluebird-Estate-with-two-way-Airbnb-and-VRBO-calendar-sync.

## Calendar synchronization

Publish a suite to generate its private `.ics` export URL in the Calendar Connections box. Add Airbnb and/or Vrbo iCalendar feed URLs there to import blocked dates. Use **Sync calendars now** on the suite to fetch its configured feeds immediately, or **Sync Now** under Bluebird Booking → Calendar Synchronization to fetch every suite's feeds. Successful imports immediately update website availability and the exported calendars.

The Calendar Synchronization page also controls automatic import refreshes at 5, 10, 15, or 30 minutes. WordPress scheduled tasks run when the site receives traffic; sites that use a system cron can call WordPress cron to ensure the selected interval is observed even during quiet periods.
