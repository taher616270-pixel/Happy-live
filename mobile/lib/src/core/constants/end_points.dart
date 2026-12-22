import 'dart:core';
import 'dart:io';
import 'package:flutter/foundation.dart' show kIsWeb;

import 'package:flutter/foundation.dart' show kIsWeb;

class EndPoints {
  const EndPoints._();

  // BOOTSTRAP API URL: the app needs this BEFORE it can reach the backend, so it
  // cannot itself come from the backend. It is injected at build time
  // (flutter build ... --dart-define=API_BASE_URL=https://<host>); the default
  // is the Happy Live production server so a build without the define still
  // reaches the live API instead of calling the web origin.
  static const domainURL = String.fromEnvironment('API_BASE_URL',
      defaultValue: 'https://happy-live.ethiodeploy.app');
  static const baseURL = "$domainURL/api";

  // Per-app object-storage base. The AUTHORITATIVE value is the
  // server's `storage_url` (applied via RemoteAppConfig.applyFromSettings ->
  // setStorageBaseUrl on each /config/settings fetch). This mutable field is the
  // cold-start bootstrap, neutral by default (empty) and overridable per build,
  // never hardcoded to a bucket:
  //   flutter build ... --dart-define=STORAGE_URL=https://storage.googleapis.com/<bucket>/
  static String _storageURL = _normalizeStorageBase(
      const String.fromEnvironment('STORAGE_URL', defaultValue: ''));

  /// Live storage base. Backed by a mutable field so the const->runtime switch
  /// keeps every existing `EndPoints.storageURL` read working unchanged.
  static String get storageURL => _storageURL;

  /// Every consumer joins by plain concatenation (`storageURL + relativePath`),
  /// so the base MUST always end in '/'. Admin panels and build defines get
  /// typed both ways ("...com" / "...com/") — a missing slash silently glues
  /// the path onto the host (…amazonaws.comfiles/x.png) and every image in the
  /// app 404s. Normalizing here fixes it for ALL sources at once.
  static String _normalizeStorageBase(String url) {
    final trimmed = url.trim();
    if (trimmed.isEmpty) return '';
    return trimmed.endsWith('/') ? trimmed : '$trimmed/';
  }

  /// Apply the server-driven storage base (admin panel -> DB -> /config/settings).
  /// Ignores empty so a late/blank config can never wipe the bootstrap value.
  static void setStorageBaseUrl(String url) {
    if (url.isNotEmpty) _storageURL = _normalizeStorageBase(url);
  }

  static String iosPath = "";
  static String androidPath = "";

  static String get localPath =>
      kIsWeb ? '' : (Platform.isIOS ? iosPath : androidPath);

  static String getImage(String? image) {
    if (image == null || image.isEmpty) return '';
    // An address that already names its host (http as well as https) is never prefixed again: the
    // players resolve once and the cache resolves the result a second time.
    return image.contains('https') || image.startsWith('http://') ? image : storageURL + image;
  }

  static const login = "/auth/login";
  static const emailRegister = "/auth/email/register";
  static const emailVerify = "/auth/email/verify";
  static const emailForgot = "/auth/email/forgot";
  static const emailReset = "/auth/email/reset";
  static const legalPrivacy = "/legal/privacy";
  static const legalTerms = "/legal/terms";
  static const i18nLanguages = "/i18n/languages";
  static String i18nBundle(String code) => "/i18n/bundle/$code";
  static String i18nDelta(String code) => "/i18n/delta/$code";
  static const deleteAccount = "/account/delete";
  static const deleteAccountReasons = "/account/delete-reasons";

  // search
  static String search({
    required String keyword,
    String? scope,
    String? page,
  }) {
    return scope != null
        ? "$baseURL/search/$scope?keywords=${Uri.encodeQueryComponent(keyword)}&page=${page ?? '1'}"
        // exact match, the first ten only: the server takes no page
        : "$baseURL/search?keywords=${Uri.encodeQueryComponent(keyword)}";
  }

  // GET the switchable push types, PUT one {type, enabled}.
  static const String notificationSettings = "$domainURL/api/notifications/settings";

  ///profile
  /// Extra query parameters a feature adds to the signed-in user's data request.
  static final Map<String, String> myDataQuery = {};

  static String get getMyDataUrl {
    final query = Uri(queryParameters: myDataQuery.isEmpty ? null : myDataQuery).query;
    return query.isEmpty ? "$baseURL/my-data" : "$baseURL/my-data?$query";
  }

  ///settings
  static String get logOut => "$baseURL/auth/logout";

  /// The user left the app (paused or detached); any later request is online again.
  static String get offline => "$baseURL/auth/offline";

  /// Foreground presence beat (no body). Reply: data.interval = seconds until the next beat.
  static String get presencePing => "$baseURL/auth/ping";

  /// Register/refresh this device's FCM token on the backend so pushes can be
  /// targeted between logins (the token can rotate while the app is running, not
  /// just at auth time). Body: { notification_id, device_token }.
  static String get updateNotificationId => "$baseURL/profile/notification-id";

  static String getUserData({
    required String userId,
    Map<String, String>? query,
  }) {
    if (query == null || query.isEmpty) return "$baseURL/users/$userId";
    return "$baseURL/users/$userId?${Uri(queryParameters: query).query}";
  }

  static const String configApp = "$baseURL/config/app-check";
  static const String colors = "$baseURL/colors/v2";
  static const String appSettings = "$baseURL/config/settings";

}
