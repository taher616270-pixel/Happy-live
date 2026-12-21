# Branding: name, logo, colors, and the mobile app

Two independent surfaces, changed two different ways:

- The **backend and admin panel** — name, logo, colors — change instantly
  from the panel UI. No rebuild, no redeploy.
- The **mobile app** — package identity, launcher icon, splash screen, deep
  link — is baked in at build time. Changing it means rebuilding the APK
  through one specific script.

## Backend / admin panel

All of this is in the neutral checkout by default — a fresh install already
shows sensible placeholder branding (seeded by
`database/seeders/BrandIdentityDefaultsSeeder.php`), which you replace here.

### Name and logo

**Settings → General Settings → "Brand Settings" tab** (the default tab):

- **Application Titles** — `app_title_en`, `app_title_ar`: the app's display
  name in English and Arabic.
- **Brand Images** — upload `app_logo` (any standard image format; this
  upload has no format restriction, unlike the mobile-app assets below).

Both are `settings` rows and take effect immediately on save — the panel's
own save path invalidates the relevant cache for you. No `octane:reload`
needed for this specific change.

### Colors

The app's colors are the panel's data, and the panel owns **six** of them: **Settings → App colors** has a picker and a hex box for `primary`,
`secondary`, `background` (the page), `card`, `text` and `header` (the top bar), in the light look, and a "Back to default" button. They are stored
as six `settings` rows `palette_<role>`, planted from `database/data/panel-colors.json` by a migration. Every other color of the app (58 roles, in
the light and in the dark look) is **computed** from the six by one class, `App\Support\PanelPalette`, and served by `GET /api/colors` as
`data.palette.light` / `data.palette.dark`. The dark look is computed from the same six (same identity, dark surfaces) and the admin has no control
over it. Contrast is guaranteed by the calculation, for any six values: text 4.5:1 on every surface, icons, the strong border, the bottom bar and
the status fills 3:1; a color that would not read is moved (lightness only) instead of refused. Red (danger), green (success), orange (warning) and
gold keep a fixed hue so their meaning stays clear; everything else about them comes from the six. Nothing in the app's code is a color. The older
keys (`primary_color`, `bottom_nav.*`, `card_color`...) are still answered, taken from the light look. A user sees a change after opening the app
and closing it twice: the first time it fetches and saves, the next time it applies.

**Settings → App Appearance** no longer holds any color, ramp or picture for the page, the top band or the bottom bar, and `POST /api/config/app-check`
no longer answers `app_palette`, `brand_colors` or `brand_regions` (the app reads an absent key as "not set").
The **admin panel** wears the same six colours as the app (**Settings → App colors**, one place for both); the dashboard changes at once, the app
after it is opened and closed twice. There is no separate panel colour page.

## Mobile app (APK)

This is the sibling `app/` repository — a neutral, ready-to-rebrand checkout
with placeholder identity (`com.yourbrand.app`, "YOUR BRAND",
`your-domain.com`). There is exactly one supported way to build a branded
release APK:

```
app/tools/build-client-apk.sh <name> [--out <dir>]
```

Do not build with a manual `flutter build apk` — the identity and endpoint
values are `--dart-define` build flags, and this script is the only path that
applies them safely and verifies the result. Building by hand risks shipping
an APK with the wrong backend URL or, worse, someone else's signing key.

### 1. Register your brand

Edit `app/tools/clients.sh` and fill in the neutral row (or add a new key —
either works for a single brand) in every array:

- `CLIENT_APPLICATION_ID` — your Android package ID, e.g. `com.acme.live`
- `CLIENT_ANDROID_LABEL` / `CLIENT_IOS_NAME` — the app's display name
- `CLIENT_DEEPLINK_HOST` / `CLIENT_DEEPLINK_SCHEME` — your domain / a custom
  URL scheme for deep links
- `CLIENT_DART_DEFINES` — must include `API_BASE_URL`, `STORAGE_URL`
  pointing at **your real, DNS-resolving backend**, and
  `APP_BRAND_NAME`

The build script actively checks this: it rejects `your-domain.com`,
`example.com`, `localhost`, and any domain that doesn't resolve in DNS,
failing loudly with a specific error rather than producing an APK that's
silently dead on launch.

### 2. Provide your brand assets

Create `app/tools/brand/<name>/` containing:

| File | Required | Notes |
|---|---|---|
| `logo.png` | Yes | In-app logo + splash source |
| `icon.png` | Yes | Launcher icon source, **1024×1024** |
| `splash-color` | No | A hex color (e.g. `#FEC901`) for the splash background |
| `google-services.json` | Yes, for Firebase Auth to work | From your own Firebase project's Android app |
| `key.properties` | Yes | Android signing config (`storePassword`, `keyAlias`, `storeFile`) |
| your `.jks` keystore | Yes | Named exactly as `storeFile` says in `key.properties` |

**These must be exactly `logo.png` and `icon.png` — not `.jpg`, not
`.jpeg`, not any other extension or filename.** The script that applies them
(`apply-identity.sh`) checks for those exact filenames; anything else simply
doesn't match the check and is skipped with no error and no warning. The
build still succeeds — with whatever logo/icon was already in place before
you ran it. If your rebrand didn't take, this is almost always why: check
the exact filename and extension.

Don't have a keystore yet? Create one:

```bash
keytool -genkeypair -v -keystore your-app.jks -keyalg RSA -keysize 2048 \
  -validity 10000 -alias your-alias
```

Keep this file and its password permanently — losing it means you can never
publish an update to the same Play Store listing again.

A note on the password: with a PKCS12 keystore (the modern default), the key
password and the store password must be identical. If they differ, the build
fails when it tries to open the key, not when it creates the keystore.

### 3. Build

From the `app/` repository root, in a bash shell (Git Bash on Windows):

```bash
tools/build-client-apk.sh <name> --out /path/to/output
```

Prerequisites on the build machine: Flutter SDK, the Android SDK's
`build-tools` (for `apksigner`), a JDK (for `keytool`), and `bash`.

The script, in order:

1. Reads your entry from `clients.sh` and validates the API domain resolves.
2. Copies your brand assets and signing files into place
   (`apply-identity.sh`, plus `google-services.json`/`key.properties`/the
   keystore).
3. **Pre-build identity guard** — confirms `applicationId` in
   `build.gradle`, `package_name` in `google-services.json`, and that your
   keystore actually opens with the password in `key.properties`. Any
   mismatch aborts before Flutter even runs.
4. Runs `flutter build apk --release` with your defines.
5. Confirms the API host is actually baked into the compiled binary (not
   just passed as a flag that got dropped somewhere in the build).
6. **Post-build signature guard** — computes the SHA-256 of the certificate
   inside the built APK and compares it against your keystore's own
   certificate, computed fresh from the `.jks` file itself. A mismatch fails
   the build and no APK is delivered — this is what prevents an old build
   (or someone else's signed APK) from ever being handed off as yours.
7. Copies the result to your `--out` directory as
   `<Name>-Live-<version>-<MMDD>.apk`.

Any guard failure stops the process with no APK produced — that's the point:
there is no path through this script that can silently ship the wrong brand
or the wrong signature.

### What the build script does *not* change

`applicationId` in `build.gradle` and `android:label` / the deep-link host in
`AndroidManifest.xml` are **verified** by the identity guard, not written by
it. Set them yourself before your first build — the guard exists to stop you
shipping a mismatch, not to fix one.

Android's `namespace` value in `build.gradle` (distinct from
`applicationId`) is also not touched by this tooling. It's an internal
Gradle/Java package-naming detail, invisible in the installed app, the Play
Store listing, or anything a user sees — only `applicationId` determines the
app's real identity.
