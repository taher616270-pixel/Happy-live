import 'dart:convert';
import 'dart:math';

import 'package:crypto/crypto.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_web_auth_2/flutter_web_auth_2.dart';
import 'package:general/src/features/advanced_login/account_binding_end_points.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/firebase_config_store.dart';

/// The URL scheme the server's relay hands the person back to (iOS: APP_URL_SCHEME, Android: the callback activity in native.yaml).
/// The server's `advanced_login.social_scheme` must be the same.
const String socialCallbackScheme = 'appgo';

/// What the server's `/firebase-config` says about one OAuth-code platform (Facebook, TikTok, X, Snapchat) under `<type>Login`:
/// where the platform's page is and with what to open it. It never carries the secret. Absent: the platform is not set up on this server.
class SocialOAuthConfig extends Equatable {
  const SocialOAuthConfig({
    required this.authorizeUrl,
    required this.clientIdParam,
    required this.clientId,
    required this.scope,
    required this.redirectUri,
    required this.pkce,
  });

  final String authorizeUrl;
  final String clientIdParam;
  final String clientId;
  final String scope;
  final String redirectUri;
  final bool pkce;

  static SocialOAuthConfig? fromJson(Object? raw) {
    if (raw is! Map) return null;
    String text(String key) => (raw[key] ?? '').toString().trim();
    final config = SocialOAuthConfig(
      authorizeUrl: text('authorizeUrl'),
      clientIdParam: text('clientIdParam').isEmpty ? 'client_id' : text('clientIdParam'),
      clientId: text('clientId'),
      scope: text('scope'),
      redirectUri: text('redirectUri'),
      pkce: raw['pkce'] == true,
    );
    final usable = config.authorizeUrl.startsWith('https://') && config.clientId.isNotEmpty && config.redirectUri.isNotEmpty;
    return usable ? config : null;
  }

  /// The platform's config from the payload the server served, null when the platform is not set up.
  static SocialOAuthConfig? ofType(String type) => fromJson(FirebaseConfigStore.instance.payloadValue('${type}Login'));

  @override
  List<Object?> get props => [authorizeUrl, clientIdParam, clientId, scope, redirectUri, pkce];
}

/// The proof and the page of one sign-in attempt: a fresh random state (checked on the way back) and PKCE verifier.
class SocialOAuthAttempt {
  SocialOAuthAttempt._(this.state, this.verifier);

  @visibleForTesting
  SocialOAuthAttempt.withValues(this.state, this.verifier);

  factory SocialOAuthAttempt.fresh([Random? random]) {
    final rng = random ?? Random.secure();
    String token(int bytes) => base64Url.encode(List<int>.generate(bytes, (_) => rng.nextInt(256))).replaceAll('=', '');
    return SocialOAuthAttempt._(token(24), token(48));
  }

  final String state;
  final String verifier;

  String get challenge => base64Url.encode(sha256.convert(utf8.encode(verifier)).bytes).replaceAll('=', '');

  Uri authorizeUri(SocialOAuthConfig config) => Uri.parse(config.authorizeUrl).replace(queryParameters: {
        config.clientIdParam: config.clientId,
        'redirect_uri': config.redirectUri,
        'response_type': 'code',
        'scope': config.scope,
        'state': state,
        if (config.pkce) ...{'code_challenge': challenge, 'code_challenge_method': 'S256'},
      });
}

/// The platform refused or the person closed the page.
class SocialOAuthCanceled implements Exception {
  const SocialOAuthCanceled();
}

/// The answer of a social login: the account and its session.
class SocialLoginAnswer extends Equatable {
  const SocialLoginAnswer({required this.data});

  final MyDataModel data;

  @override
  List<Object?> get props => [data];
}

/// The round trip of every OAuth-code platform: the platform's page in the browser, the one-time code back through the server's relay,
/// then the server's `login` with that code. The id of the account is what the server gets from the platform, never anything sent here.
class SocialSignInDataSource {
  SocialSignInDataSource({
    required this.type,
    required this.dio,
    SocialOAuthConfig? Function()? config,
    Future<String> Function(String url, String scheme)? browser,
    Future<String?> Function()? notificationToken,
  })  : _config = config ?? (() => SocialOAuthConfig.ofType(type)),
        _browser = browser ?? _openBrowser,
        _notificationToken = notificationToken ?? _fcmToken;

  final String type;
  final DioFactory dio;
  final SocialOAuthConfig? Function() _config;
  final Future<String> Function(String url, String scheme) _browser;
  final Future<String?> Function() _notificationToken;

  static Future<String> _openBrowser(String url, String scheme) => FlutterWebAuth2.authenticate(url: url, callbackUrlScheme: scheme);

  static Future<String?> _fcmToken() => FirebaseMessaging.instance.getToken();

  /// The one-time code the platform's page ended in, after the state came back as it left. Canceled when the person closed the page or the platform refused.
  Future<String> authorize(SocialOAuthConfig config, SocialOAuthAttempt attempt) async {
    final String callback;
    try {
      callback = await _browser(attempt.authorizeUri(config).toString(), socialCallbackScheme);
    } on Exception {
      throw const SocialOAuthCanceled();
    }
    final query = Uri.parse(callback).queryParameters;
    final code = query['code'] ?? '';
    if (code.isEmpty || query['error'] != null || query['state'] != attempt.state) throw const SocialOAuthCanceled();
    return code;
  }

  /// The page and its code. Throws [SocialOAuthCanceled] when the platform is not set up, the person closes the page or the platform refuses.
  Future<({SocialOAuthConfig config, SocialOAuthAttempt attempt, String code})> authorizeFresh() async {
    final config = _config();
    if (config == null) throw const SocialOAuthCanceled();
    final attempt = SocialOAuthAttempt.fresh();
    return (config: config, attempt: attempt, code: await authorize(config, attempt));
  }

  /// The server's `login` with the code. The id of the account is what the server gets from the platform, nothing sent here.
  Future<BaseResponse<SocialLoginAnswer>> login(({SocialOAuthConfig config, SocialOAuthAttempt attempt, String code}) page, {bool isMulti = false}) async {
    final String deviceId = await dio.ensureDeviceId();
    String? notificationId;
    try {
      notificationId = await _notificationToken();
    } catch (error) {
      Methods.printLog('FCM token unavailable: $error');
    }

    final response = await dio.post(EndPoints.login, data: {
      'type': type,
      'code': page.code,
      if (page.config.pkce) 'code_verifier': page.attempt.verifier,
      'device_token': deviceId,
      'notification_id': notificationId,
      if (isMulti) 'is_multi': true,
    });

    final MyDataModel data = MyDataModel.fromJson(response.data['data']);
    return BaseResponse<SocialLoginAnswer>.fromJson(response.data, fromJsonT: (_) => SocialLoginAnswer(data: data));
  }

  Future<BaseResponse<SocialLoginAnswer>> signIn({bool isMulti = false}) async => login(await authorizeFresh(), isMulti: isMulti);

  /// The use case as the shared flow runs it. A canceled page throws (the flow shows nothing for it); a failure of the server's answer is a result.
  ResultFuture<BaseResponse<SocialLoginAnswer>> call({bool isMulti = false}) async {
    final page = await authorizeFresh();
    return execute<BaseResponse<SocialLoginAnswer>>(() => login(page, isMulti: isMulti));
  }

  /// Links the platform account to the signed-in account: the server takes the identity from the code, never from anything sent here.
  /// Returns the server's message; throws [SocialOAuthCanceled] when the page does not end in a code.
  Future<String> bind() async {
    final page = await authorizeFresh();
    final response = await dio.post(AccountBindingEndPoints.bind, data: {
      'social_type': type,
      'code': page.code,
      if (page.config.pkce) 'code_verifier': page.attempt.verifier,
    });
    return response.data['message'];
  }
}
