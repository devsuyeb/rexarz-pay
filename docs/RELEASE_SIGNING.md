# Android Release Signing & Play Protect Appeal Guide

To ensure every GitHub Release APK is signed with your official release certificate (instead of a debug key) and ready for Google Play Protect review:

## 1. GitHub Repository Secrets

In your GitHub repository → **Settings → Secrets and variables → Actions**, add:

| Secret Name | Value |
| :--- | :--- |
| `ANDROID_KEYSTORE_BASE64` | Base64 string of `rexarz-release.jks` (`base64 -w 0 android/rexarz-release.jks`) |
| `ANDROID_STORE_PASSWORD` | Your keystore password |
| `ANDROID_KEY_ALIAS` | Your key alias (e.g. `rexarz`) |
| `ANDROID_KEY_PASSWORD` | Your key password |

Once these 4 secrets are set, pushing any tag like `v1.2.0` builds a properly release-signed `rexarz-pay-v1.2.0.apk` with `applicationId = com.rexarz.pay` and HTTPS-only networking (`usesCleartextTraffic = false`).

---

## 2. Submitting to Google Play Protect Appeal

1. Download your release-signed `rexarz-pay-v*.apk`.
2. Open the [Google Play Protect Appeal Form](https://support.google.com/googleplay/android-developer/contact/protectappeals).
3. Attach or link the signed APK, provide your package name (`com.rexarz.pay`), and explain:
   - Rexarz Pay is an open-source self-hosted MFS payment verification tool (`https://github.com/devsuyeb/rexarz-pay`).
   - Merchants explicitly install it on their own phone, grant `RECEIVE_SMS` / `READ_SMS`, and pair it with their own HTTPS server (`HMAC-SHA256` signed) to verify incoming bKash, Nagad, Rocket, and Upay payment confirmations.
