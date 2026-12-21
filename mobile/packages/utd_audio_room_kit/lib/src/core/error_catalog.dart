/// The kit's catalog of stable error codes.
///
/// Every code the engine documents (Error Reference, section 20 of the integration guide) plus the
/// few the kit raises itself has one entry here: a [UTDErrorInfo] with the end-user [message],
/// the developer [hint], and what to do about it ([UTDErrorAction]), in English, Arabic and Hindi.
///
/// Additive by design. Nothing here changes an exception type, a status code or a message the
/// kit already produced; a body with no `code`, or a code this table does not know, resolves to
/// [utdUnknownError] and the kit behaves exactly as it did before.
library;

import '../api/token_api.dart';
import 'log.dart';

/// What the app should do about an error.
enum UTDErrorAction {
  /// Your integration is wrong (missing header, bad field). Fix it; retrying unchanged is useless.
  fixIntegration,

  /// Transient. Retry with backoff.
  retryWithBackoff,

  /// Final for this request or session. Do not retry.
  doNotRetry,

  /// The user token is no longer valid. Mint a new one, then retry once.
  refreshToken,

  /// Not something the app or the user can fix. The project owner contacts UTD support.
  contactSupport,
}

/// Every code, as the engine spells it. Same strings the engine sends in the `code` field.
class UTDErrorCode {
  const UTDErrorCode._();

  // 401
  static const String tokenExpired = 'token_expired';
  static const String sessionSuperseded = 'session_superseded';
  static const String missingCredentials = 'missing_credentials';
  static const String invalidCredentials = 'invalid_credentials';
  static const String invalidUserToken = 'invalid_user_token';
  static const String clientSecretDisabled = 'client_secret_disabled';
  // 403
  static const String appkeyIdentityMintDisabled = 'appkey_identity_mint_disabled';
  static const String roomTypeDisabled = 'room_type_disabled';
  static const String streamingDisabled = 'streaming_disabled';
  static const String typeNotEnabled = 'type_not_enabled';
  static const String userBanned = 'user_banned';
  static const String clientSuspended = 'client_suspended';
  static const String originNotAllowed = 'origin_not_allowed';
  static const String featureNotEnabled = 'feature_not_enabled';
  static const String projectSuspended = 'project_suspended';
  static const String projectSuspendedBalance = 'project_suspended_balance';
  static const String projectSuspendedUnpaid = 'project_suspended_unpaid';
  static const String projectSuspendedManual = 'project_suspended_manual';
  static const String projectSuspendedAbuse = 'project_suspended_abuse';
  // 409
  static const String idempotencyKeyReused = 'idempotency_key_reused';
  static const String roomFull = 'room_full';

  /// Raised by the kit itself (never sent by the engine): the user's seat was gone when the session came back after a drop.
  static const String seatLost = 'seat_lost';

  /// Raised by the kit itself (never sent by the engine): the user refused the microphone permission, so the seat was not taken.
  static const String micPermissionDenied = 'mic_permission_denied';

  /// The engine refused a seat take because the room has no seat grid (`seat_count` is 0): nobody called `setupSeats` for it. A room the
  /// engine closed when it was empty and then opened again (everyone was gone for a while, then came back) starts without a grid. The kit
  /// reports it on `onError` too (4.0.4); the reason is also on `lastSeatError` (`no_seat_grid`).
  static const String noSeatGrid = 'no_seat_grid';
  // 422
  static const String missingRoomOrUserId = 'missing_room_or_user_id';
  static const String invalidParameter = 'invalid_parameter';
  static const String deviceIdRequired = 'device_id_required';
  // 429
  static const String projectRateLimited = 'project_rate_limited';
  static const String userRateLimited = 'user_rate_limited';
  static const String tokenRateLimited = 'token_rate_limited';
  static const String identityRateLimited = 'identity_rate_limited';
  static const String reportRateLimited = 'report_rate_limited';
  static const String sessionCooldown = 'session_cooldown';
  static const String maxConcurrentRooms = 'max_concurrent_rooms';
  static const String maxConcurrentRecordings = 'max_concurrent_recordings';
  static const String pkReinviteCooldown = 'pk_reinvite_cooldown';
  // 5xx
  static const String tokenGenerationFailed = 'token_generation_failed';
  static const String internalError = 'internal_error';
  static const String requestTimeout = 'request_timeout';
  // 429 (generic: channel and client-event limits) and 502
  static const String rateLimited = 'rate_limited';
  static const String mediaUpdateFailed = 'media_update_failed';

  /// Raised by the kit, never sent by the engine: no HTTP response at all (offline, DNS, TLS).
  static const String networkError = 'network_error';

  /// Returned when the error carries no code, or one this kit version does not know.
  static const String unknown = 'unknown';
}

/// One catalog entry. Languages are `en`, `ar` and `hi`.
class UTDErrorInfo {
  final String code;
  final UTDErrorAction action;

  final String _en, _ar, _hi;
  final String _hintEn, _hintAr, _hintHi;

  const UTDErrorInfo(
    this.code,
    this.action, {
    required String en,
    required String ar,
    required String hi,
    required String hintEn,
    required String hintAr,
    required String hintHi,
  })  : _en = en,
        _ar = ar,
        _hi = hi,
        _hintEn = hintEn,
        _hintAr = hintAr,
        _hintHi = hintHi;

  /// Whether the same call may succeed later without any change on your side.
  bool get retryable =>
      action == UTDErrorAction.retryWithBackoff || action == UTDErrorAction.refreshToken;

  /// Safe to show an end user: never mentions billing, credentials or internals.
  /// [lang] is `en`, `ar` or `hi` (a region suffix such as `ar_EG` is accepted). Anything else,
  /// and Hindi until [UTDErrorCatalog.hindiReviewed] is true, gives English.
  String message(String lang) => _pick(lang, _en, _ar, _hi);

  /// For the developer (logs, dashboards). Not for the end user. Same fallback rules as [message].
  String hint(String lang) => _pick(lang, _hintEn, _hintAr, _hintHi);

  String _pick(String lang, String en, String ar, String hi) {
    final l = lang.toLowerCase().split(RegExp('[-_]')).first;
    if (l == 'ar' && ar.isNotEmpty) return ar;
    if (l == 'hi' && hi.isNotEmpty && UTDErrorCatalog.hindiReviewed) return hi;
    return en;
  }
}

/// Catalog switches.
class UTDErrorCatalog {
  const UTDErrorCatalog._();

  /// The Hindi texts below are a proposal that has NOT been reviewed by a Hindi speaker yet.
  /// While this is false, Hindi resolves to English. It flips to true in the release that
  /// ships the reviewed text.
  static const bool hindiReviewed = false;

  /// All entries, in the order of the engine's Error Reference.
  static List<UTDErrorInfo> get all => _entries;
}

/// The entry for [code] (case-insensitive), or [utdUnknownError] when it is null or unknown.
UTDErrorInfo utdErrorInfo(String? code) {
  if (code == null) return utdUnknownError;
  final c = code.trim().toLowerCase();
  for (final e in _entries) {
    if (e.code == c) return e;
  }
  return utdUnknownError;
}

/// The stable code for [error]: the engine's `code` when it is an engine refusal that carries
/// one; `network_error` when the token call got no HTTP response at all; otherwise `unknown`.
String utdErrorCodeOf(Object error) {
  if (error is UTDEngineRefusal) {
    final c = error.code;
    if (c != null && c.trim().isNotEmpty) return c.trim().toLowerCase();
  }
  if (error is UTDTokenException &&
      error.statusCode == null &&
      !error.message.startsWith('Malformed token response')) {
    return UTDErrorCode.networkError;
  }
  return UTDErrorCode.unknown;
}

/// Fallback for a missing or unrecognised code: the kit's generic behaviour, unchanged.
const UTDErrorInfo utdUnknownError = UTDErrorInfo(
  UTDErrorCode.unknown,
  UTDErrorAction.retryWithBackoff,
  en: 'Something went wrong. Please try again.',
  ar: 'حدث خطأ ما. حاول مرة أخرى.',
  hi: 'कुछ गलत हो गया। कृपया फिर से कोशिश करें।',
  hintEn: 'The response carried no code, or a code this kit version does not know. Branch on the HTTP status.',
  hintAr: 'الرد بلا كود أو بكود لا يعرفه هذا الإصدار من الكِت. اعتمد على حالة HTTP.',
  hintHi: 'जवाब में कोई कोड नहीं था या इस कोड को यह किट संस्करण नहीं जानता। HTTP स्टेटस पर निर्भर करें।',
);

const String _suspEn = 'This room is unavailable right now. Please try again later.';
const String _suspAr = 'الغرفة غير متاحة حاليًا. حاول مرة أخرى لاحقًا.';
const String _suspHi = 'यह रूम अभी उपलब्ध नहीं है। कृपया बाद में फिर कोशिश करें।';

const String _unreachEn = 'The service could not be reached. Please try again later.';
const String _unreachAr = 'تعذّر الوصول إلى الخدمة. حاول لاحقًا.';
const String _unreachHi = 'सेवा तक पहुँच नहीं हो सकी। कृपया बाद में कोशिश करें।';

const String _slowEn = 'Too many requests. Please wait a moment.';
const String _slowAr = 'طلبات كثيرة. انتظر قليلًا.';
const String _slowHi = 'बहुत ज़्यादा अनुरोध। कृपया थोड़ा रुकें।';

const List<UTDErrorInfo> _entries = [
  UTDErrorInfo(UTDErrorCode.tokenExpired, UTDErrorAction.refreshToken,
      en: 'Your session expired. Reconnecting.',
      ar: 'انتهت جلستك. جارٍ إعادة الاتصال.',
      hi: 'आपका सेशन समाप्त हो गया। फिर से जुड़ रहे हैं।',
      hintEn: 'The user_token lifetime ended. Mint a new one from your backend.',
      hintAr: 'انتهت صلاحية user_token. أنشئ توكن جديدًا من الباكند.',
      hintHi: 'user_token की अवधि समाप्त हो गई। अपने बैकएंड से नया टोकन बनाएँ।'),
  UTDErrorInfo(UTDErrorCode.sessionSuperseded, UTDErrorAction.doNotRetry,
      en: 'You signed in on another device.',
      ar: 'سجّلت الدخول من جهاز آخر.',
      hi: 'आपने किसी दूसरे डिवाइस पर साइन इन किया है।',
      hintEn: 'Show a "signed in elsewhere" state. Do not reconnect automatically.',
      hintAr: 'اعرض حالة «تم الدخول من جهاز آخر». لا تعد الاتصال تلقائيًا.',
      hintHi: '"दूसरे डिवाइस पर साइन इन" दिखाएँ। अपने आप दोबारा न जुड़ें।'),
  UTDErrorInfo(UTDErrorCode.missingCredentials, UTDErrorAction.fixIntegration,
      en: _unreachEn, ar: _unreachAr, hi: _unreachHi,
      hintEn: 'App id/key or user token headers are missing. A bug in the integration; do not retry.',
      hintAr: 'ترويسات معرّف التطبيق/المفتاح أو user token ناقصة. خلل في التكامل؛ لا تعد المحاولة.',
      hintHi: 'ऐप आईडी/की या user token हेडर गायब हैं। इंटीग्रेशन में गलती; दोबारा कोशिश न करें।'),
  UTDErrorInfo(UTDErrorCode.invalidCredentials, UTDErrorAction.fixIntegration,
      en: _unreachEn, ar: _unreachAr, hi: _unreachHi,
      hintEn: 'Unknown app id, or key/secret mismatch. Check the project credentials; if you rotated the App Key, ship the new one.',
      hintAr: 'معرّف تطبيق غير معروف أو مفتاح/سر غير مطابق. راجع بيانات المشروع؛ وإن غيّرت App Key فوزّع الجديد.',
      hintHi: 'ऐप आईडी अज्ञात है या की/सीक्रेट मेल नहीं खाता। प्रोजेक्ट क्रेडेंशियल जाँचें; App Key बदला हो तो नई की भेजें।'),
  UTDErrorInfo(UTDErrorCode.invalidUserToken, UTDErrorAction.refreshToken,
      en: 'Your session is no longer valid. Reconnecting.',
      ar: 'جلستك لم تعد صالحة. جارٍ إعادة الاتصال.',
      hi: 'आपका सेशन अब मान्य नहीं है। फिर से जुड़ रहे हैं।',
      hintEn: 'The user_token is malformed, tampered with, or not for this project. The kit mints a new one on each redial attempt, with backoff, and does not stop by itself; if it keeps failing, check the mint path you supplied.',
      hintAr: 'user_token تالف أو معدّل أو ليس لهذا المشروع. يصكّ الكِت توكن جديدًا عند كل محاولة إعادة اتصال بتمهّل ولا يتوقف من تلقاء نفسه؛ إن استمر الفشل فراجع مسار الصكّ الذي وفّرته.',
      hintHi: 'user_token गलत, छेड़छाड़ वाला या इस प्रोजेक्ट का नहीं है। किट हर पुनः-कनेक्ट प्रयास पर बैकऑफ़ के साथ नया टोकन बनाता है और अपने आप नहीं रुकता; लगातार विफल हो तो आपके दिए मिंट पथ की जाँच करें।'),
  UTDErrorInfo(UTDErrorCode.clientSecretDisabled, UTDErrorAction.fixIntegration,
      en: _unreachEn, ar: _unreachAr, hi: _unreachHi,
      hintEn: 'The project accepts user tokens only; call this route with a user token, not the client secret.',
      hintAr: 'المشروع يقبل user token فقط؛ استدعِ المسار بـuser token لا بالـclient secret.',
      hintHi: 'प्रोजेक्ट केवल user token स्वीकार करता है; इस रूट पर client secret नहीं, user token भेजें।'),
  UTDErrorInfo(UTDErrorCode.appkeyIdentityMintDisabled, UTDErrorAction.fixIntegration,
      en: _unreachEn, ar: _unreachAr, hi: _unreachHi,
      hintEn: 'Minting a user identity with the App Key is closed. Update to utd_audio_room_kit 4.0 / utd_live_room_kit 4.0 and mint from your backend (tokenProvider); see doc/upgrade-4.0-token-provider.md.',
      hintAr: 'إنشاء هوية مستخدم بالـApp Key مغلق. حدّث إلى utd_audio_room_kit 4.0 / utd_live_room_kit 4.0 وأنشئها من الباكند (tokenProvider)؛ راجع doc/upgrade-4.0-token-provider.md.',
      hintHi: 'App Key से यूज़र आइडेंटिटी बनाना बंद है। utd_audio_room_kit 4.0 / utd_live_room_kit 4.0 पर अपडेट करें और अपने बैकएंड (tokenProvider) से बनाएँ; doc/upgrade-4.0-token-provider.md देखें।'),
  UTDErrorInfo(UTDErrorCode.roomTypeDisabled, UTDErrorAction.doNotRetry,
      en: 'This room type is not available.',
      ar: 'نوع الغرفة هذا غير متاح.',
      hi: 'यह रूम प्रकार उपलब्ध नहीं है।',
      hintEn: 'This room type is not enabled for the project. Enable it for the project or hide it in the UI.',
      hintAr: 'نوع الغرفة غير مفعّل للمشروع. فعّله للمشروع أو أخفِه من الواجهة.',
      hintHi: 'यह रूम प्रकार प्रोजेक्ट के लिए सक्षम नहीं है। इसे सक्षम करें या UI में छिपाएँ।'),
  UTDErrorInfo(UTDErrorCode.streamingDisabled, UTDErrorAction.doNotRetry,
      en: 'Live streaming is not available.',
      ar: 'البث المباشر غير متاح.',
      hi: 'लाइव स्ट्रीमिंग उपलब्ध नहीं है।',
      hintEn: 'Streaming is not enabled for the project.',
      hintAr: 'البث غير مفعّل للمشروع.',
      hintHi: 'प्रोजेक्ट के लिए स्ट्रीमिंग सक्षम नहीं है।'),
  UTDErrorInfo(UTDErrorCode.typeNotEnabled, UTDErrorAction.doNotRetry,
      en: 'This service is not available.',
      ar: 'هذه الخدمة غير متاحة.',
      hi: 'यह सेवा उपलब्ध नहीं है।',
      hintEn: 'The product type is not enabled for the project (older engines).',
      hintAr: 'نوع المنتج غير مفعّل للمشروع (محركات أقدم).',
      hintHi: 'प्रोजेक्ट के लिए यह प्रोडक्ट प्रकार सक्षम नहीं है (पुराने इंजन)।'),
  UTDErrorInfo(UTDErrorCode.userBanned, UTDErrorAction.doNotRetry,
      en: 'You have been banned from this room.',
      ar: 'تم حظرك من هذه الغرفة.',
      hi: 'आपको इस रूम से प्रतिबंधित कर दिया गया है।',
      hintEn: 'A decision about the person, not the account.',
      hintAr: 'قرار بشأن الشخص لا الحساب.',
      hintHi: 'यह व्यक्ति के बारे में निर्णय है, अकाउंट के बारे में नहीं।'),
  UTDErrorInfo(UTDErrorCode.clientSuspended, UTDErrorAction.contactSupport,
      en: _suspEn, ar: _suspAr, hi: _suspHi,
      hintEn: 'The whole client account is suspended. The app cannot fix it; contact UTD support.',
      hintAr: 'حساب العميل بالكامل موقوف. التطبيق لا يستطيع إصلاحه؛ تواصل مع دعم UTD.',
      hintHi: 'पूरा क्लाइंट अकाउंट निलंबित है। ऐप इसे ठीक नहीं कर सकता; UTD सपोर्ट से संपर्क करें।'),
  UTDErrorInfo(UTDErrorCode.originNotAllowed, UTDErrorAction.fixIntegration,
      en: _unreachEn, ar: _unreachAr, hi: _unreachHi,
      hintEn: 'The browser Origin is not on the project allow list. Ask the project owner to add it.',
      hintAr: 'الـOrigin غير مدرج في قائمة المشروع. اطلب من مالك المشروع إضافته.',
      hintHi: 'ब्राउज़र Origin प्रोजेक्ट की अनुमत सूची में नहीं है। प्रोजेक्ट मालिक से जुड़वाएँ।'),
  UTDErrorInfo(UTDErrorCode.featureNotEnabled, UTDErrorAction.doNotRetry,
      en: 'This feature is not available.',
      ar: 'هذه الميزة غير متاحة.',
      hi: 'यह सुविधा उपलब्ध नहीं है।',
      hintEn: 'The service (messaging, pk, recording, signaling) is not enabled for the project. Hide it in the UI, or enable it.',
      hintAr: 'الخدمة (messaging أو pk أو recording أو signaling) غير مفعّلة للمشروع. أخفِها أو فعّلها.',
      hintHi: 'यह सेवा (messaging, pk, recording, signaling) प्रोजेक्ट के लिए सक्षम नहीं है। UI में छिपाएँ या सक्षम करें।'),
  UTDErrorInfo(UTDErrorCode.projectSuspended, UTDErrorAction.contactSupport,
      en: _suspEn, ar: _suspAr, hi: _suspHi,
      hintEn: 'The project is suspended. Do not retry in a loop. The cause is visible to your backend only (project_suspended_*).',
      hintAr: 'المشروع موقوف. لا تكرر المحاولة في حلقة. السبب يظهر للباكند فقط (project_suspended_*).',
      hintHi: 'प्रोजेक्ट निलंबित है। लूप में दोबारा कोशिश न करें। कारण केवल आपके बैकएंड को दिखता है (project_suspended_*)।'),
  UTDErrorInfo(UTDErrorCode.projectSuspendedBalance, UTDErrorAction.contactSupport,
      en: _suspEn, ar: _suspAr, hi: _suspHi,
      hintEn: 'Suspended because the balance is exhausted. Top up.',
      hintAr: 'موقوف لنفاد الرصيد. اشحن الرصيد.',
      hintHi: 'बैलेंस खत्म होने से निलंबित। बैलेंस रीचार्ज करें।'),
  UTDErrorInfo(UTDErrorCode.projectSuspendedUnpaid, UTDErrorAction.contactSupport,
      en: _suspEn, ar: _suspAr, hi: _suspHi,
      hintEn: 'Suspended for an unpaid invoice. Pay it.',
      hintAr: 'موقوف لفاتورة غير مدفوعة. سدّدها.',
      hintHi: 'बिना भुगतान वाले इनवॉइस के कारण निलंबित। भुगतान करें।'),
  UTDErrorInfo(UTDErrorCode.projectSuspendedManual, UTDErrorAction.contactSupport,
      en: _suspEn, ar: _suspAr, hi: _suspHi,
      hintEn: 'Suspended by an administrator. Contact UTD support.',
      hintAr: 'أوقفه مسؤول. تواصل مع دعم UTD.',
      hintHi: 'एडमिन द्वारा निलंबित। UTD सपोर्ट से संपर्क करें।'),
  UTDErrorInfo(UTDErrorCode.projectSuspendedAbuse, UTDErrorAction.contactSupport,
      en: _suspEn, ar: _suspAr, hi: _suspHi,
      hintEn: 'Suspended for abuse. Contact UTD support.',
      hintAr: 'موقوف بسبب إساءة استخدام. تواصل مع دعم UTD.',
      hintHi: 'दुरुपयोग के कारण निलंबित। UTD सपोर्ट से संपर्क करें।'),
  UTDErrorInfo(UTDErrorCode.idempotencyKeyReused, UTDErrorAction.fixIntegration,
      en: 'This action was already submitted.',
      ar: 'تم إرسال هذا الإجراء من قبل.',
      hi: 'यह कार्रवाई पहले ही भेजी जा चुकी है।',
      hintEn: 'The same Idempotency-Key was used with a different request. Use a fresh key per action.',
      hintAr: 'استُخدم نفس Idempotency-Key مع طلب مختلف. استخدم مفتاحًا جديدًا لكل إجراء.',
      hintHi: 'वही Idempotency-Key किसी दूसरे अनुरोध के साथ उपयोग हुई। हर कार्रवाई के लिए नई की रखें।'),
  UTDErrorInfo(UTDErrorCode.micPermissionDenied, UTDErrorAction.doNotRetry,
      en: 'The microphone is needed to take a seat. Allow it in the app settings and try again.',
      ar: 'المايك مطلوب لتجلس على مقعد. اسمح به من إعدادات التطبيق ثم حاول مرة أخرى.',
      hi: 'सीट लेने के लिए माइक्रोफ़ोन चाहिए। ऐप सेटिंग में अनुमति दें और फिर कोशिश करें।',
      hintEn: 'Raised by the kit when the user refused the RECORD_AUDIO permission: the seat take is not sent (a seat without a microphone is a seat nobody can speak from). Send the user to the app settings, then let them try again.',
      hintAr: 'يرفعه الكيت عندما يرفض المستخدم إذن RECORD_AUDIO: لا يُرسل طلب أخذ المقعد (مقعد بلا مايك لا يتحدث منه أحد). وجّه المستخدم لإعدادات التطبيق ثم دعه يحاول مرة أخرى.',
      hintHi: 'किट तब उठाता है जब उपयोगकर्ता RECORD_AUDIO अनुमति मना कर दे: सीट लेने का अनुरोध नहीं भेजा जाता (बिना माइक वाली सीट से कोई बोल नहीं सकता)। उपयोगकर्ता को ऐप सेटिंग में भेजें, फिर दोबारा कोशिश करने दें।'),
  UTDErrorInfo(UTDErrorCode.noSeatGrid, UTDErrorAction.fixIntegration,
      en: 'This room has no seats yet.',
      ar: 'هذه الغرفة بلا مقاعد بعد.',
      hi: 'इस रूम में अभी सीटें नहीं हैं।',
      hintEn: 'The room has no seat grid (seat_count is 0): nobody called setupSeats for it. The engine closes a room when it is empty and opens a new one when someone joins again, and the new one starts without seats. The host (or an admin) must call seatController.setupSeats(...) when the room is opened again; do it on every join as host, not only the first. Other users: tell them to wait for the host.',
      hintAr: 'الغرفة بلا شبكة مقاعد (seat_count يساوي 0): لم يستدعِ أحد setupSeats لها. يغلق المحرّك الغرفة إذا فرغت ويفتح غرفة جديدة عند دخول أحد من جديد، والجديدة تبدأ بلا مقاعد. على المضيف (أو المشرف) استدعاء seatController.setupSeats(...) كلما فُتحت الغرفة من جديد، وفي كل دخول كمضيف وليس أول مرة فقط. للمستخدمين الآخرين: اطلب منهم انتظار المضيف.',
      hintHi: 'रूम में सीट ग्रिड नहीं है (seat_count 0 है): किसी ने उसके लिए setupSeats नहीं बुलाया। रूम खाली होने पर इंजन उसे बंद कर देता है और दोबारा कोई जुड़े तो नया रूम खुलता है, जो बिना सीटों के शुरू होता है। होस्ट (या एडमिन) को रूम दोबारा खुलने पर seatController.setupSeats(...) बुलाना चाहिए, हर बार होस्ट के रूप में जुड़ने पर, सिर्फ पहली बार नहीं। बाकी उपयोगकर्ताओं को होस्ट का इंतज़ार करने को कहें।'),
  UTDErrorInfo(UTDErrorCode.seatLost, UTDErrorAction.doNotRetry,
      en: 'You lost your seat while the connection was down. Take a seat again to speak.',
      ar: 'فقدتَ مقعدك أثناء انقطاع الاتصال. اجلس على مقعد من جديد لتتحدث.',
      hi: 'कनेक्शन टूटने के दौरान आपकी सीट चली गई। बोलने के लिए फिर से सीट लें।',
      hintEn: 'Raised by the kit when the room no longer shows the user on the seat they held before a drop (the engine released it, or someone else took it). See UTDAudioRoom.onSeatLost.',
      hintAr: 'يرفعه الكيت عندما لا تُظهر الغرفة المستخدم على المقعد الذي كان عليه قبل الانقطاع (حرّره المحرّك أو أخذه غيره). راجع UTDAudioRoom.onSeatLost.',
      hintHi: 'किट तब उठाता है जब रूम उपयोगकर्ता को उस सीट पर नहीं दिखाता जो ड्रॉप से पहले उसके पास थी (इंजन ने छोड़ी या किसी और ने ली)। UTDAudioRoom.onSeatLost देखें।'),
  UTDErrorInfo(UTDErrorCode.roomFull, UTDErrorAction.doNotRetry,
      en: 'This room is full.',
      ar: 'الغرفة ممتلئة.',
      hi: 'यह रूम भर चुका है।',
      hintEn: 'The room is at its participant limit (max_participants). Offer another room.',
      hintAr: 'الغرفة وصلت حد المشاركين (max_participants). اعرض غرفة أخرى.',
      hintHi: 'रूम अपनी प्रतिभागी सीमा (max_participants) पर है। कोई दूसरा रूम सुझाएँ।'),
  UTDErrorInfo(UTDErrorCode.missingRoomOrUserId, UTDErrorAction.fixIntegration,
      en: _unreachEn, ar: _unreachAr, hi: _unreachHi,
      hintEn: 'user_id or room_id is missing.',
      hintAr: 'user_id أو room_id ناقص.',
      hintHi: 'user_id या room_id गायब है।'),
  UTDErrorInfo(UTDErrorCode.invalidParameter, UTDErrorAction.fixIntegration,
      en: _unreachEn, ar: _unreachAr, hi: _unreachHi,
      hintEn: 'A field is missing or invalid; the engine names it in `param`. Do not retry unchanged.',
      hintAr: 'حقل ناقص أو غير صالح؛ المحرّك يذكره في `param`. لا تعد المحاولة بلا تعديل.',
      hintHi: 'कोई फ़ील्ड गायब या अमान्य है; इंजन उसे `param` में बताता है। बिना बदले दोबारा न भेजें।'),
  UTDErrorInfo(UTDErrorCode.deviceIdRequired, UTDErrorAction.fixIntegration,
      en: _unreachEn, ar: _unreachAr, hi: _unreachHi,
      hintEn: 'The operator requires device_id. Send a stable per-install id.',
      hintAr: 'المشغّل يشترط device_id. أرسل معرّفًا ثابتًا لكل تثبيت.',
      hintHi: 'ऑपरेटर device_id अनिवार्य करता है। हर इंस्टॉल के लिए स्थिर आईडी भेजें।'),
  UTDErrorInfo(UTDErrorCode.projectRateLimited, UTDErrorAction.retryWithBackoff,
      en: _slowEn, ar: _slowAr, hi: _slowHi,
      hintEn: 'The project-wide rate limit was hit. Back off and retry.',
      hintAr: 'تم بلوغ حد المعدل على مستوى المشروع. تمهّل ثم أعد المحاولة.',
      hintHi: 'प्रोजेक्ट-स्तर की रेट लिमिट पूरी हुई। रुककर दोबारा कोशिश करें।'),
  UTDErrorInfo(UTDErrorCode.userRateLimited, UTDErrorAction.retryWithBackoff,
      en: _slowEn, ar: _slowAr, hi: _slowHi,
      hintEn: 'This user hit a rate limit. Back off and retry.',
      hintAr: 'هذا المستخدم بلغ حد المعدل. تمهّل ثم أعد المحاولة.',
      hintHi: 'इस यूज़र की रेट लिमिट पूरी हुई। रुककर दोबारा कोशिश करें।'),
  UTDErrorInfo(UTDErrorCode.tokenRateLimited, UTDErrorAction.retryWithBackoff,
      en: _slowEn, ar: _slowAr, hi: _slowHi,
      hintEn: 'Token issuance rate limit. Back off; do not loop.',
      hintAr: 'حد معدل إصدار التوكن. تمهّل ولا تكرر في حلقة.',
      hintHi: 'टोकन जारी करने की रेट लिमिट। रुकें; लूप में न चलाएँ।'),
  UTDErrorInfo(UTDErrorCode.identityRateLimited, UTDErrorAction.retryWithBackoff,
      en: _slowEn, ar: _slowAr, hi: _slowHi,
      hintEn: 'Identity creation rate limit. Back off and retry.',
      hintAr: 'حد معدل إنشاء الهويات. تمهّل ثم أعد المحاولة.',
      hintHi: 'आइडेंटिटी बनाने की रेट लिमिट। रुककर दोबारा कोशिश करें।'),
  UTDErrorInfo(UTDErrorCode.reportRateLimited, UTDErrorAction.retryWithBackoff,
      en: 'You have sent too many reports. Please wait.',
      ar: 'أرسلت بلاغات كثيرة. انتظر قليلًا.',
      hi: 'आपने बहुत ज़्यादा रिपोर्ट भेजी हैं। कृपया रुकें।',
      hintEn: 'Report rate limit.',
      hintAr: 'حد معدل البلاغات.',
      hintHi: 'रिपोर्ट रेट लिमिट।'),
  UTDErrorInfo(UTDErrorCode.sessionCooldown, UTDErrorAction.retryWithBackoff,
      en: 'You are signed in on another device. Please wait a few seconds.',
      ar: 'أنت مسجّل الدخول على جهاز آخر. انتظر ثوانيَ قليلة.',
      hi: 'आप दूसरे डिवाइस पर साइन इन हैं। कुछ सेकंड रुकें।',
      hintEn: 'A different device claimed the session inside the 10 s takeover window. Wait a few seconds.',
      hintAr: 'جهاز مختلف طلب الجلسة خلال نافذة الاستبدال (10 ث). انتظر ثوانيَ.',
      hintHi: 'दूसरे डिवाइस ने 10 सेकंड की टेकओवर विंडो में सेशन लिया। कुछ सेकंड रुकें।'),
  UTDErrorInfo(UTDErrorCode.maxConcurrentRooms, UTDErrorAction.doNotRetry,
      en: 'The limit of live rooms has been reached.',
      ar: 'تم بلوغ الحد الأقصى للغرف المباشرة.',
      hi: 'लाइव रूम की सीमा पूरी हो गई है।',
      hintEn: 'The project cap on concurrent rooms. Close a room or raise the cap.',
      hintAr: 'حد المشروع للغرف المتزامنة. أغلق غرفة أو ارفع الحد.',
      hintHi: 'प्रोजेक्ट की एक साथ चलने वाले रूम की सीमा। कोई रूम बंद करें या सीमा बढ़ाएँ।'),
  UTDErrorInfo(UTDErrorCode.maxConcurrentRecordings, UTDErrorAction.doNotRetry,
      en: 'The limit of recordings has been reached.',
      ar: 'تم بلوغ الحد الأقصى للتسجيلات.',
      hi: 'रिकॉर्डिंग की सीमा पूरी हो गई है।',
      hintEn: 'The project cap on concurrent recordings (recording is not currently offered).',
      hintAr: 'حد المشروع للتسجيلات المتزامنة (التسجيل غير متاح حاليًا).',
      hintHi: 'प्रोजेक्ट की रिकॉर्डिंग सीमा (रिकॉर्डिंग अभी उपलब्ध नहीं है)।'),
  UTDErrorInfo(UTDErrorCode.pkReinviteCooldown, UTDErrorAction.retryWithBackoff,
      en: 'Please wait before inviting again.',
      ar: 'انتظر قبل إعادة الدعوة.',
      hi: 'दोबारा आमंत्रित करने से पहले रुकें।',
      hintEn: 'PK re-invite cooldown. Retry later.',
      hintAr: 'فترة انتظار إعادة دعوة PK. أعد المحاولة لاحقًا.',
      hintHi: 'PK री-इन्वाइट कूलडाउन। बाद में कोशिश करें।'),
  UTDErrorInfo(UTDErrorCode.tokenGenerationFailed, UTDErrorAction.retryWithBackoff,
      en: 'Could not join. Please try again.',
      ar: 'تعذّر الانضمام. حاول مرة أخرى.',
      hi: 'जुड़ नहीं सके। कृपया फिर से कोशिश करें।',
      hintEn: 'The engine could not sign the media token. Retry with backoff; report to UTD if it persists.',
      hintAr: 'تعذّر على المحرّك توقيع توكن الوسائط. أعد المحاولة بتمهّل؛ أبلغ UTD إن استمر.',
      hintHi: 'इंजन मीडिया टोकन साइन नहीं कर सका। बैकऑफ़ के साथ दोबारा कोशिश करें; बनी रहे तो UTD को बताएँ।'),
  UTDErrorInfo(UTDErrorCode.internalError, UTDErrorAction.retryWithBackoff,
      en: 'Something went wrong on our side. Please try again.',
      ar: 'حدث خطأ من جانبنا. حاول مرة أخرى.',
      hi: 'हमारी तरफ़ से कुछ गड़बड़ हुई। कृपया फिर से कोशिश करें।',
      hintEn: 'Unexpected failure in the authentication step. Retry with backoff; report to UTD if it persists.',
      hintAr: 'فشل غير متوقع في خطوة المصادقة. أعد المحاولة بتمهّل؛ أبلغ UTD إن استمر.',
      hintHi: 'ऑथेंटिकेशन चरण में अप्रत्याशित विफलता। बैकऑफ़ के साथ कोशिश करें; बनी रहे तो UTD को बताएँ।'),
  UTDErrorInfo(UTDErrorCode.requestTimeout, UTDErrorAction.retryWithBackoff,
      en: 'The request timed out. Please try again.',
      ar: 'انتهت مهلة الطلب. حاول مرة أخرى.',
      hi: 'अनुरोध का समय समाप्त हो गया। कृपया फिर से कोशिश करें।',
      hintEn: 'The engine time limit was exceeded. Retry with backoff.',
      hintAr: 'تجاوز الطلب المهلة. أعد المحاولة بتمهّل.',
      hintHi: 'इंजन की समय सीमा पार हुई। बैकऑफ़ के साथ कोशिश करें।'),
  UTDErrorInfo(UTDErrorCode.rateLimited, UTDErrorAction.retryWithBackoff,
      en: 'Too many requests. Please wait a moment.',
      ar: 'طلبات كثيرة. انتظر قليلًا.',
      hi: 'बहुत ज़्यादा अनुरोध। कृपया थोड़ी देर रुकें।',
      hintEn: 'A generic rate limit was hit (for example a channel or client-event limit). Back off and retry.',
      hintAr: 'تم بلوغ حد عام للطلبات (مثل حد القنوات أو الأحداث). أعد المحاولة بتمهّل.',
      hintHi: 'एक सामान्य दर सीमा पूरी हुई (जैसे चैनल या क्लाइंट-इवेंट सीमा)। बैकऑफ़ के साथ दोबारा कोशिश करें।'),
  UTDErrorInfo(UTDErrorCode.mediaUpdateFailed, UTDErrorAction.retryWithBackoff,
      en: 'Could not update the audio or video right now. Please try again.',
      ar: 'تعذّر تحديث الصوت أو الفيديو الآن. حاول مرة أخرى.',
      hi: 'अभी ऑडियो या वीडियो अपडेट नहीं हो सका। कृपया फिर से कोशिश करें।',
      hintEn: 'The media server refused a mute or role update (502). The participant state did not change. Retry after a short backoff.',
      hintAr: 'رفض خادم الوسائط تحديث كتم أو دور (502). حالة المشارك لم تتغير. أعد المحاولة بعد تمهّل قصير.',
      hintHi: 'मीडिया सर्वर ने म्यूट या रोल अपडेट अस्वीकार किया (502)। प्रतिभागी की स्थिति नहीं बदली। थोड़ी देर बाद कोशिश करें।'),
  UTDErrorInfo(UTDErrorCode.networkError, UTDErrorAction.retryWithBackoff,
      en: 'No connection. Check your internet and try again.',
      ar: 'لا يوجد اتصال. تحقق من الإنترنت وحاول مرة أخرى.',
      hi: 'कनेक्शन नहीं है। इंटरनेट जाँचकर फिर कोशिश करें।',
      hintEn: 'No HTTP response at all (offline, DNS, TLS). Raised by the kit, not by the engine.',
      hintAr: 'لا يوجد رد HTTP إطلاقًا (انقطاع، DNS، TLS). يصدره الكِت لا المحرّك.',
      hintHi: 'कोई HTTP जवाब नहीं (ऑफ़लाइन, DNS, TLS)। यह किट देता है, इंजन नहीं।'),
];

/// Codes whose refusal this kit already handled before the catalog existed. Their behaviour
/// is untouched; the catalog only describes them. (`session_superseded`, `idempotency_key_reused`,
/// `missing_room_or_user_id`, `max_concurrent_rooms` and `max_concurrent_recordings` are NOT here any more: 3.9.0
/// retried them, which the engine's Error Reference says not to, so 3.10.0 stops on them, as a stated change.)
const Set<String> _preCatalogCodes = {
  UTDErrorCode.tokenExpired,
  UTDErrorCode.appkeyIdentityMintDisabled,
  UTDErrorCode.roomTypeDisabled,
  UTDErrorCode.streamingDisabled,
  UTDErrorCode.typeNotEnabled,
  UTDErrorCode.userBanned,
  UTDErrorCode.clientSuspended,
  UTDErrorCode.projectSuspended,
  // A 403 is already a terminal UTDServiceNotAvailableException; pinned so the catalog adds nothing.
  UTDErrorCode.originNotAllowed,
  UTDErrorCode.featureNotEnabled,
};

/// True for a code introduced with the catalog whose entry says no retry can help
/// (fix the integration, do not retry, contact support). Codes the kit already handled return
/// false so their behaviour does not change.
bool utdIsFinalCode(String? code) {
  if (code == null || _preCatalogCodes.contains(code)) return false;
  final info = utdErrorInfo(code);
  if (identical(info, utdUnknownError)) return false;
  return !info.retryable;
}

/// Calls the app's `onError` with the catalog text for [code] in [lang]. The callback is the app's code: if it
/// throws, the kit logs and carries on, so a bug in an app's handler can never stop the kit's own error path
/// (the retry/exit UI that follows a failed connect).
void utdDeliverError(void Function(String code, String message)? onError, String code, String lang) {
  if (onError == null) return;
  try {
    onError(code, utdErrorInfo(code).message(lang));
  } catch (e) {
    utdLog(() => '[UTDAudioRoom] onError callback threw (ignored): $e');
  }
}
