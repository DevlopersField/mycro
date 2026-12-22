# MyCRM Call App (Android)

Pairs with the MyCRM WordPress plugin, uploads call events and call recordings to the lead timeline.

**Status: source only. Not compiled or tested on a device yet.** Build with the GitHub Action
(Actions → Build Android APK → Run workflow → download artifact `mycrm-call-app-apk`) or Android Studio.

Flow: Pair (server + 8-letter code, or `mycrmapp://pair?server=…&code=…` link) → allow permissions (call log,
audio, all-files access) → every 15 min WorkManager sends new call-log rows (`devices/call-events`) and uploads the
matching recording from the folder (`devices/recordings/upload`). Folder default comes from CRM Settings → Mobile App.

Sideload only: all-files access is not allowed on Google Play for this use. Recording calls may need consent under local law.
