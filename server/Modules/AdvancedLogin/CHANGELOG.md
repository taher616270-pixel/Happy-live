# Changelog

## [1.1.19] - 2026-11-25
- Docs only: FEATURE.md says the phone add-on has 5 routes (check-phone, send-otp, forget_password, change_phone, reset_password), not 6. No change to the API or the data.

## [1.1.18] - 2026-11-21
- Tests only: five tests no longer depend on what other modules registered (the Profile module asks for photo, birthday and country at a sign-up, and registers the avatar call; the scratch server of the install test had LoginPhone closed). They clear those registrations or open LoginPhone themselves. No change to the API or the data.

## [1.1.17] - 2026-11-21
- Texts only: the Arabic texts write the word ID (and Client ID) in English, as the owner decided (11-08, 10-19); six texts of the Google card and its messages changed. No change to the keys, the API or the data.

## [1.1.16] - 2026-11-10
- Panel only: the Test connection card closes with the kit's attached save bar (one button, its own text and icon) instead of a hand-made button row. No change to the API or the data.

## [1.1.15] - 2026-11-10
- Panel only: this sign-in method's Third Party card names the `login` group, so every sign-in method is ONE "Login" tab with a section each (the group itself is registered by Advanced Login; an old ?svc=tp-<card> link opens that tab). No change to the API or the data.

## [1.1.14] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Something went wrong, invalid login method, Test connection, Test the connection. The panel and the API read the same texts from the base. No behaviour change

## [1.1.13] - 2026-11-07
- New partial `settings/method_test` (the Test connection card, moved out of `method_guide` unchanged). `method_guide` still draws it under the steps; a tab that wants it under its own keys form passes `deferTest` and includes `method_test` itself (the three phone tabs do). No change for the other methods.

## [1.1.12] - 2026-11-05
- The log line of a Google sign-up whose picture could not be kept holds the kind of the error (its class, its code, the SQLSTATE of a database error), not the exception's message: that message can carry a file path or the SQL with its values.

## [1.1.11] - 2026-11-05
- The Arabic texts write the company names in English, as the owner decided (Google, Apple, Huawei, Facebook, TikTok, Snapchat, X, WhatsApp, Firebase, Twilio): the app texts, the server's messages, the feature's name and description and its market page. The market page also uses the glossary's words (البريد الإلكتروني, الهاتف, كلمة المرور). No behaviour changed.

## [1.1.10] - 2026-11-04
- Fix: a Google, Apple, Huawei or social sign-in step that fails for a reason nobody threw on purpose (a database error, an SDK error) is logged with its class, its code and, for a database error, its SQLSTATE and the driver's error number, not with the exception's message: that message is the SQL with its values (the email, the provider's id of the person, the device token). The log line of a failed device-history check at a Google sign-up says the same and no more.

## [1.1.9] - 2026-11-04
- A bind request that names a platform (social_type) no open sign-in method takes (an unknown name, the right name in capital letters, an add-on that is not installed or is switched off, a value that is not text) is told to the base as asking for a method that does not exist: the feature answers the call `login.bind_asks_missing_method` (the base asks it; with this feature absent the base's own default stands).
- The Google sign-in rules no longer validate `lat` and `long`: nothing reads them and the app does not send them.
- Fix: a bind request whose `social_type` is a list or a map (`social_type[]=x`) no longer raises a PHP error in the check of whose identity the request carries for Facebook, TikTok, X and Snapchat (it was answered as a generic 407): a list names no platform, so none of them carries it, and the question about a missing method refuses it.
- `IdentityOwner` can run any check-and-write of an identity under its lock (`locked`) and keeps the lock until the surrounding transaction commits or rolls back: the first sign-in of Apple and Huawei, which creates its account inside the login's transaction, takes it too.

## [1.1.8] - 2026-11-04
- Linking an Apple or Huawei identity is checked and saved under one lock per identity, and an identity held by a deleted account counts as held (the sign-in takes a person back into their deleted account, so a second account with the same id would be left behind). Two links of one identity at once can no longer both pass the check.
- GET account/links says whether the account already holds a password (`password.set`), so the app asks for a password only when there is none to keep.
- The masks of the email and the number never show a whole address or more than half of a number (a one-letter address shows none of it).
- The title of the account-links section reads "Your account is linked to:" (Arabic too).

## [1.1.7] - 2026-11-04
- New GET account/links: how the signed-in account signs in (email and number masked), which open sign-in methods it holds, and whether its password can be changed (needs an email or a number). Google leaves a bind request that names another platform to that platform.
- The words of the account-settings screen (the email and number the account is linked to, the link sheet) are its own, in Arabic too.

## [1.1.6] - 2026-11-03
- The upgrade that folds the login_google add-on into this feature no longer calls an application class: it forgets the google_login_enabled cache slots itself (same slots, same result), so it runs with nothing but the database when migrations ship first.

## [1.1.5] - 2026-11-03
- Fix: The migrations inventory (`Database/migrations.inventory.json`) is regenerated after the build 9 merge; no behaviour change.

## [1.1.4] - 2026-11-02
- The account-binding endpoint and the resend clock now live inside the feature itself (no shared component in the app); behaviour is unchanged.

## [1.1.3] - 2026-11-02
- A platform id is found by an exact (BINARY) match: an id that differs only by case is another person, not the same account. docs/login-social-keys.md tells the PKCE limit of Facebook and TikTok and the App Links step before production.

## [1.1.2] - 2026-11-02
- The setup guide methods take the optional variant like the shared HasSetupGuide contract (setupGuide / testConnection). A Google sign-in refused by its own switch answers the translated "invalid login method"; the upgrade forgets the google_login_enabled cache through SettingsService::forgetSettingCaches. Merged with the social add-ons (Facebook, TikTok, X, Snapchat). The refusals of the social methods (missing code, invalid code, account restricted, not configured) have en/ar texts.

## [1.1.1] - 2026-11-02
- The shared home of the OAuth-code sign-ins (Facebook, TikTok, X, Snapchat): Services/Social (provider, login method, accounts, config check), the relay route GET /api/login-social/{type}/callback, and the shared panel tab. The public user answer no longer carries facebook_id; a platform that holds its id answers its own bind flag.

## [1.1.0] - 2026-11-02
- Google has its own switch inside the sign-in feature (panel: Third Party Settings, Google Login; setting google_login_enabled, no row means on). The upgrade carries a closed login_google add-on over as a closed switch, so it does not open Google. The server tells the app (googleLoginEnabled, on only with a client id) and a switched-off Google is refused on sign-in, recall and bind. The refusal of a mismatched google_id is translated.
- Sign in with Google is part of this feature, no longer the add-on login_google: its code, tests, texts and the google_client_id setting move here; one switch (advanced_login). A migration forgets the add-on's switch row and registrations (an open Google switch stays open). users.google_id and the setting do not change.
- A deleted account of another Google identity is refused before it is restored, and a deleted account is found by the Google identity before the email.
- A setup guide for the sign-in methods: HasSetupGuide, the shared panel partial (steps, values to copy, test of the connection) and POST admin/login-methods/{type}/test; Google has its guide.

## [1.0.19] - 2026-11-01
- Tests follow the base first-info rule: with no feature asking for details a new Google, Apple or Huawei account signs in with is_first and needs_info false; a feature registered in FirstInfo with a missing field makes needs_info true (cases added).

## [1.0.18] - 2026-11-01
- completeLogin hands the provider data to the base firstInfoPrefillPlace; no behaviour change on the server.

## [1.0.17] - 2026-11-01
- Every sign-in ends on the app layout; the first-info details screen is judged by the base gate from needs_info, so completeLogin no longer opens the old add-information screen or carries isFirst / third-party data.

## [1.0.16] - 2026-10-31
- Youssef's round 2 tests (P1..P7).

## [1.0.15] - 2026-10-31
- Youssef's login-wave review: his 12 attack tests and a test that profile/update never writes phone, email, uid or firebase_uid; the Huawei tests send an audience.

## [1.0.14] - 2026-10-31
- Refusal messages in the add-on's own en and ar files (no bare English reaches the app).

## [1.0.13] - 2026-10-31
- Tests follow the base: install counts the module's own migrations; the seam guard skips test folders; the base guard DeadPagesRemovedTest left for the base.

## [1.0.12] - 2026-10-30
- Feature name and description in en and ar; login-method tests follow the error catalogue message.

## [1.0.11] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.0.10] - 2026-10-29
- Round 13: portal roles registered again, login/UrlValidator/array-input hardening, generic naming

## [1.0.9] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.0.8] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.0.7] - 2026-10-27
- Features install alone on a base: unique keys declared as slot alters, guarded reads of users.phone, idempotent renames

## [1.0.6] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.0.5] - 2026-10-27
- The base installs no longer carry this feature: its config (queue, log, disk, gateway keys, sidebar entries), its migrations and its language texts moved in from the base (same migration names and bytes, texts copied as they were).

## [1.0.4] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json.

## [1.0.3] - 2026-10-30
- Tests helpers that named this feature moved into Modules/AdvancedLogin/Tests (names identical; namespace and paths only).

Every released version of this module, newest first. The date is the day the version was released; the notes are what a buyer reads.

## [1.0.2] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.0.1] - 2026-10-25
- Its tests moved into the module (Modules/AdvancedLogin/Tests) from the base's tests/ folder; same tests, no code change.

## [1.0.0] - 2026-10-20
- First release as a module of its own: the sign-in methods beyond email and password live in this feature: it decides which methods are open and how a refused sign-in is answered, without naming the account.
