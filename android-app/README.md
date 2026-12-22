# MyCRM Call App (Android)

Pairs with the MyCRM WordPress plugin, uploads call events and call recordings to the lead timeline.

**Status: source only. Not compiled or tested on a device yet.** Build with the GitHub Action
(Actions → Build Android APK → Run workflow → download artifact `mycrm-call-app-apk`) or Android Studio.

Flow: Pair (server + 8-letter code, or `mycrmapp://pair?server=…&code=…` link) → allow permissions (call log,
audio, all-files access) → every 15 min WorkManager sends new call-log rows (`devices/call-events`) and uploads the
matching recording from the folder (`devices/recordings/upload`). Folder default comes from CRM Settings → Mobile App.

Sideload only: all-files access is not allowed on Google Play for this use. Recording calls may need consent under local law.

## Where this lives
- This folder: `/Users/viraj/Local Sites/leadcrm/apk/` (outside the web root, next to the WordPress site). Same source as `android-app/` in the GitHub repo.
- Plugin: `/Users/viraj/Local Sites/leadcrm/app/public/wp-content/plugins/mycrm-standalone/`.
- Keep both in sync: change code here, copy to `android-app/` in the repo, push; the GitHub Action builds `app-debug.apk`.
- Built APK goes to: CRM → Settings → Mobile App → "Upload the APK to this server".

## Build on this Mac (needs Android Studio / SDK, not installed yet)
`cd "/Users/viraj/Local Sites/leadcrm/apk" && gradle assembleDebug` → `app/build/outputs/apk/debug/app-debug.apk`
