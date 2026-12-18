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

The app's code is neutral: its name, package id, icon, splash screen and deep link are set once by `tools/apply-identity.sh`, and the address of your server is given
to the build. Nothing else in the code carries a brand. Run everything below from the root of the app's project (the folder with `pubspec.yaml`), in a bash shell (Git Bash
on Windows).

### The features of the app

Skip this when the app has no feature of the market. The ZIP of a feature holds `app/`: copy what is inside it over the app's project, then register it. Do it
once for all the features, before the steps below.

```bash
cp -r /path/to/<feature>/app/. .
bash tools/apply-features.sh
```

Without `apply-features.sh` the build passes and the feature is not in the app. The script needs Python 3; if Git Bash on Windows does not find it, run
`python tools/apply_features.py`, then `flutter pub get`. `lib/src/app_modules.dart` now names the module of each feature.

### 1. Your art and your names

Make the folder `tools/brand/<name>/` (any short name, such as `mybrand`) with:

| File | Required | Notes |
|---|---|---|
| `logo.png` | Yes | the logo in the app and on the splash screen |
| `icon.png` | Yes | the launcher icon, **1024x1024** |
| `splash-color` | No | a hex color (such as `#FEC901`) for the splash background |
| `stat-icon.png` | No | the small icon of a notification: white on transparent |
| `identity` | No | the values of step 2 as lines (`app-id: com.acme.app`, `name: Acme`...), instead of the flags |

**The names must be exactly `logo.png` and `icon.png`, and the files real PNG files.** A `logo.jpg` is skipped without an error, and the build keeps the picture that was there.

### 2. Apply them

The script finds the project through git, so a project made from an unpacked archive needs `git init` once.
It also needs Python 3 with Pillow (it draws the icon of the notifications):

```bash
pip install pillow
git init && git add -A && git commit -m "first"
tools/apply-identity.sh mybrand --app-id com.acme.app --name "Acme" --description "Acme app" --url-scheme acme --deep-link-host acme.com
```

It prints one line for each value it set, regenerates the icons and the splash screen, and ends with `apply-identity: done`. A line that starts with `!!` is a step that
failed. Running it again with the same values changes nothing. Choose the application id with care: it can never change after the first release on a store.

### 3. The signing key

```bash
keytool -genkeypair -keystore android/app/upload.jks -alias upload -keyalg RSA -keysize 2048 -validity 10000
```

Describe it in `android/key.properties` (git ignores both files); `storeFile` is relative to `android/app`:

```properties
storePassword=...
keyPassword=...
keyAlias=upload
storeFile=upload.jks
```

With a PKCS12 keystore (the default of a modern JDK) the two passwords must be the same: if they differ, the build fails when it opens the key. Keep the file and its
password for good: **without them you can never publish an update of the same app.**

### 4. Build

```bash
flutter build apk --release --dart-define=API_BASE_URL=https://yourdomain.com
```

`API_BASE_URL` is the host only, without `/api` and without a slash at the end. A build without it starts an app that reaches no server. For push notifications put the
`google-services.json` of the same application id in `android/app/` before you build. The app's own `README.md` has the other build values.
