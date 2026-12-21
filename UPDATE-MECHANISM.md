# MyCRM Private One-Click Update Mechanism

## Implemented in v1.7.0

MyCRM can check a private HTTPS release manifest and offer the update through the normal
WordPress **Plugins** update screen. No plugin-editor editing is used.

Security controls:

- Manifest and ZIP URLs must use HTTPS.
- Manifest must contain `version`, `download_url`, `sha256`, `signature`, and optional `changelog`.
- Signature is RSA-SHA256 over `version|download_url|sha256`, verified with the public key saved in
  **Settings → Advanced → Private One-Click Updates**.
- Downloaded ZIP SHA-256 is verified before installation; mismatch stops the update.
- Manifest responses are cached for six hours.
- Failures are logged and do not fatal the site.
- Previous version is recorded before a verified update download.

## Manifest Example

```json
{
  "version": "1.7.1",
  "download_url": "https://example.com/mycrm/mycrm-standalone-1.7.1.zip",
  "sha256": "64-character-hex-sha256",
  "signature": "base64-rsa-sha256-signature",
  "changelog": "Release notes"
}
```

## Release Signing

Generate keys once and keep the private key offline:

```bash
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out mycrm-update-private.pem
openssl pkey -in mycrm-update-private.pem -pubout -out mycrm-update-public.pem
sha256sum mycrm-standalone.zip
printf '%s' '1.7.1|https://example.com/mycrm/mycrm-standalone-1.7.1.zip|SHA256_HERE' \
  | openssl dgst -sha256 -sign mycrm-update-private.pem \
  | openssl base64 -A
```

Paste only the public key into MyCRM Settings. Never upload or share the private key.

## Hosting Options and Cost

1. **GitHub Releases + manifest on GitHub Pages/raw file:** usually free for public releases;
   private repositories need an authenticated download design, so do not put a GitHub token in the plugin.
2. **Own website/object storage/CDN:** typically low cost; best control and private URLs can be short-lived.
3. **WordPress.org:** free distribution and updates, but public listing/review rules apply.
4. **Manual ZIP upload:** free fallback; keep using it until the release host and signing key are ready.

## Rollback

Before updating, keep the previous ZIP and a full site/database backup. If a release fails QA,
re-upload the previous ZIP through **Plugins → Add New Plugin → Upload Plugin → Replace current**,
or restore the host backup. Database migrations are additive, but a backup is still required.

## GitHub Private Repository Updates (v1.7.1)

Default repository: `DevlopersField/mycro`.

1. Publish a GitHub Release with tag `vX.Y.Z`.
2. Attach `mycrm-standalone.zip` and optionally `mycrm-standalone.zip.sha256`.
3. In MyCRM **Settings → Advanced**, keep the repository value and save a fine-grained GitHub token
   with read-only Contents access to that repository. The token field is masked; blank keeps the saved token.
4. Click **Check Update Now**, then use **WordPress Admin → Plugins → Update Now**.

The updater downloads the release ZIP asset through the GitHub API with the Authorization header.
If a `.sha256` asset is present, the checksum must match before installation. The signed-manifest
updater remains available as a fallback. Never commit the GitHub token to the repository.
