# MyCRM Call App (Android)

Pairs with the MyCRM WordPress plugin, uploads call events and call recordings to the lead timeline.

**Status: source only. Not compiled or tested on a device yet.** Build with the GitHub Action
(Actions → Build Android APK → Run workflow → download artifact `mycrm-call-app-apk`) or Android Studio.

Flow: Pair (server + 8-letter code, or `mycrmapp://pair?server=…&code=…` link) → allow permissions (call log,
audio, all-files access) → every 15 min WorkManager sends new call-log rows (`devices/call-events`) and uploads the
matching recording from the folder (`devices/recordings/upload`). Folder default comes from CRM Settings → Mobile App.

Sideload only: all-files access is not allowed on Google Play for this use. Recording calls may need consent under local law.

## Where this lives
- This folder: `<your-site-folder>/apk/` (outside the web root, next to the WordPress site). Same source as `android-app/` in the GitHub repo.
- Plugin: `<your-site-folder>/app/public/wp-content/plugins/mycrm-standalone/`.
- Keep both in sync: change code here, copy to `android-app/` in the repo, push; the GitHub Action builds `app-debug.apk`.
- Built APK goes to: CRM → Settings → Mobile App → "Upload the APK to this server".

## Build on this Mac (needs Android Studio / SDK, not installed yet)
`cd "<your-site-folder>/apk" && gradle assembleDebug` → `app/build/outputs/apk/debug/app-debug.apk`


## Signing (so phone updates install over old versions)
A key file is kept OUTSIDE the repo at `<your-site-folder>/apk-signing/mycrm-release.p12` (password `android`, alias `androiddebugkey`).
One-time setup on GitHub: Settings > Secrets and variables > Actions > New repository secret:
- Name `ANDROID_KEYSTORE_B64`, value = output of `base64 -i "<your-site-folder>/apk-signing/mycrm-release.p12" | pbcopy`
Never commit the key file. Without the secret, builds still work but are signed with a random key, so users must uninstall before updating.
