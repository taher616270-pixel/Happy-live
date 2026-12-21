import 'dart:async';
import 'dart:convert';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:general/src/core/base/notification_clearing.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/auth_service.dart';
import 'package:general/src/core/services/firebase_config_store.dart';
import 'package:general/src/core/services/notification/fcm_token_sync.dart';
import 'package:general/src/core/services/notification/push_payload.dart';
import 'package:general/src/app_modules.dart';
import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/base/push_kinds.dart';

// FCM HYBRID — background isolate. This runs in a SEPARATE isolate spawned by
// the OS for data messages while the app is backgrounded/terminated; it has no
// access to the main isolate's runtime (panel-driven) Firebase config or DI.
//
// It PREFERS the runtime (panel-driven) identity: it reads the PERSISTED config
// the main isolate already saved (SharedPreferences/JSON file — both are
// readable cross-isolate) WITHOUT any network call (the OS background budget is
// tiny), and initializes Firebase with those explicit [FirebaseOptions]. When
// nothing is persisted yet (e.g. the very first cold push right after install,
// before the main isolate has ever fetched the config) it falls back to
// Firebase.initializeApp() WITHOUT options, so the NATIVE google-services.json /
// GoogleService-Info.plist guarantees FCM still works. The native files are the
// floor; the persisted runtime config is the preferred ceiling.
@pragma('vm:entry-point')
Future<void> handleBackgroundMessage(RemoteMessage remoteMessage) async {
  // Separate isolate: the owner of the push's kind leaves what it needs for the main isolate (it builds the same registry from the app's modules).
  try {
    PushKinds.collect(appModules);
    await PushKinds.receivedInBackground(remoteMessage.data);
  } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'handleBackgroundMessage.collect'); }
  if (Firebase.apps.isNotEmpty) return;
  try {
    final FirebaseOptions? options =
        await FirebaseConfigStore.instance.loadPersistedOnly();
    if (options != null) {
      await Firebase.initializeApp(options: options);
      return;
    }
  } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'handleBackgroundMessage.firebaseInit');
    // Fall through to the native default below.
  }
  await Firebase.initializeApp();
}

/// Outcome of the launch-push readiness gate (see
/// [NotificationService.dispatchReadiness]).
enum DispatchReadiness { dispatch, retry, drop }

/// What the in-app notice of a push shows, and the push a tap on it opens.
typedef PushNotice = ({String title, String body, String imageUrl, RemoteNotificationModel push});

/// Web push needs the project's VAPID key at build time:
///   flutter build web --dart-define=FIREBASE_VAPID_KEY=<key>
/// plus web/firebase-messaging-sw.js filled with the same web config the
/// panel serves. Without the key, web push stays off (foreground in-app
/// notices still work) instead of failing token registration.
const String _firebaseVapidKey =
    String.fromEnvironment('FIREBASE_VAPID_KEY', defaultValue: '');

class NotificationService {
  NotificationService._internal() {
    NotificationClearing.provide(cancelByTag);
  }

  static final NotificationService _notificationService =
      NotificationService._internal();

  factory NotificationService() => _notificationService;

  FlutterLocalNotificationsPlugin flutterLocalNotificationsPlugin =
      FlutterLocalNotificationsPlugin();

  final FlutterLocalNotificationsPlugin localNotification =
      FlutterLocalNotificationsPlugin();
  FirebaseMessaging get firebaseMessaging => FirebaseMessaging.instance;

  /// SINGLE source for the notification channel identity. The
  /// user-visible name is the runtime app display name (native app label /
  /// APP_BRAND_NAME), never a hardcoded brand; falls back to a neutral
  /// 'Notifications'. The channel id is a stable neutral constant (changing it
  /// would orphan the OS-registered channel).
  static const String _channelId = 'default_high_importance';
  static String get _channelName {
    final name = ConstantsManager.appDisplayName.trim();
    return name.isNotEmpty ? name : StringManager.notificationInbox.tr();
  }

  static String get _channelDescription =>
      StringManager.notificationChannelDescription.tr();

  AndroidNotificationChannel get _androidChannel => AndroidNotificationChannel(
        _channelId,
        _channelName,
        description: _channelDescription,
        importance: Importance.high,
        playSound: true,
        enableVibration: true,
      );

  /// Tells the owner of the push's kind (`data.data.kind`). A parse failure is recorded non-fatal and never thrown. Returns whether a kind
  /// owner took it. (The background isolate has no access to the main isolate's state, so only onMessage / opened-app / launch call this.)
  @visibleForTesting
  static bool handlePushKind(Map<String, dynamic> data) {
    try {
      return PushKinds.received(data);
    } catch (e, st) {
      Methods.recordNonFatal(e, st, reason: 'push kind payload parse');
    }
    return false;
  }

  @pragma('vm:entry-point')
  Future<void> openMessageHandler(RemoteNotificationModel message) async {
    String? type = message.type;

    if (type == null) {
      for (final reader in pushPayloadReaders.visible()) {
        type = reader.typeOf?.call(message.raw);
        if (type != null) break;
      }
    }

    Methods.printLog(
        "📩 Push Notification Received ${message.toJson()} with type: $type");

    // Capture the navigator once and bail if it is not mounted yet (terminated
    // cold-start can deliver a tap before the root navigator exists). This
    // replaces every force-unwrapped navKey.currentState!/currentContext! below
    // with a null-safe call so a push tap can never crash on launch.
    final nav = navKey.currentState;
    if (nav == null) return;
    openNotification(nav, type, message);
  }

  /// Opens the screen behind a tapped push. The base keeps only its own types
  /// (`ban-user`); every other type goes to the feature that registered a
  /// [NotificationRoute] for it (a route that throws sends the user back to the
  /// home screen). A type no route claims, or an empty one, opens the notifications page on the
  /// notification the push names; one that names none does nothing rather than dead-end the user.
  @visibleForTesting
  static void openNotification(
      NavigatorState nav, String? type, RemoteNotificationModel message) {
    switch (type) {
      case 'ban-user':
        nav.pushNamedAndRemoveUntil(Routes.welcome, (route) => false);
        return;
    }

    // held at the details gate: the notification opens once the person is let in
    if (FirstInfoGate.defer(() => openNotification(nav, type, message))) return;

    final route = notificationRouteFor(type);
    if (route != null) {
      try {
        route.open(nav, message.toJson());
      } catch (error, stack) {
        FlutterError.reportError(FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'notification routing',
          context: ErrorDescription('while opening a "$type" push'),
        ));
        openHome(nav);
      }
      return;
    }
    openInbox(nav, message.raw);
  }

  /// The payload key naming the inbox notification a push is about.
  static const String inboxIdKey = 'official_message_id';

  /// Present on every inbox push, also the ones that name no single message.
  static const String inboxTypeKey = 'inbox_type';

  /// A push no feature claims opens the notifications page on the notification that was tapped.
  @visibleForTesting
  static void openInbox(NavigatorState nav, Map<String, dynamic> raw) {
    final id = int.tryParse('${raw[inboxIdKey] ?? ''}');
    if (id == null && raw[inboxTypeKey] == null) return;
    nav.pushNamed(Routes.notificationScreen,
        arguments: id == null ? null : {'id': id});
  }

  /// Back to the first route, which is the home shell once signed in; on the
  /// sign-in screens it stays put. Nothing is pushed, so the shell is never
  /// stacked on itself.
  @visibleForTesting
  static void openHome(NavigatorState nav) =>
      nav.popUntil((route) => route.isFirst);

  /// Maximum readiness-gate attempts before giving up on a launch push.
  /// 40 attempts × 250ms ≈ 10s — generous enough for the slowest cold boot,
  /// bounded so a never-mounting navigator can't loop forever.
  static bool _appReady = false;

  /// The splash has put its first screen: a launch push waits for this so the splash never wipes it.
  static void markAppReady() => _appReady = true;

  static const int _dispatchMaxAttempts = 160;
  static const Duration _dispatchRetryDelay = Duration(milliseconds: 250);

  /// Whether a launch push should be dispatched now (navigator mounted),
  /// retried (still booting, attempts left), or dropped (cap reached). Pure so
  /// the gating decision is unit-testable without a real navigator.
  @visibleForTesting
  static DispatchReadiness dispatchReadiness({
    required bool navigatorReady,
    required int attempts,
    int maxAttempts = _dispatchMaxAttempts,
  }) {
    if (navigatorReady) return DispatchReadiness.dispatch;
    if (attempts >= maxAttempts) return DispatchReadiness.drop;
    return DispatchReadiness.retry;
  }

  /// Dispatch a pending launch [message] as soon as the root navigator is
  /// mounted, retrying on a fixed cadence and bailing after the cap so a slow
  /// boot never loses the deep-link nor a stuck boot spins forever.
  void _dispatchWhenReady(RemoteNotificationModel message, {int attempts = 0}) {
    switch (dispatchReadiness(
      navigatorReady: navKey.currentState != null && _appReady,
      attempts: attempts,
    )) {
      case DispatchReadiness.dispatch:
        openMessageHandler(message);
        break;
      case DispatchReadiness.drop:
        Methods.printLog(
            "⛔ Dropping launch push: navigator not ready after cap");
        break;
      case DispatchReadiness.retry:
        Future.delayed(
          _dispatchRetryDelay,
          () => _dispatchWhenReady(message, attempts: attempts + 1),
        );
        break;
    }
  }

  Future<void> initLocalNotification() async {
    if (kIsWeb) return; // system notifications on web come from the FCM service worker
    const android = AndroidInitializationSettings("@drawable/ic_stat_notification");
    const ios = DarwinInitializationSettings(
      requestAlertPermission: true,
      requestBadgePermission: true,
      requestSoundPermission: true,
    );
    const settings = InitializationSettings(android: android, iOS: ios);

    Methods.printLog("🔧 Initializing local notifications...");

    await localNotification.initialize(
      settings,
      onDidReceiveNotificationResponse: (response) {
        Methods.printLog(
            "📨 Local notification tapped. Payload: ${response.payload}");
        try {
          final data = jsonDecode(response.payload!);
          if (data is Map<String, dynamic> && data['open-route'] is String) {
            final openRoute = data['open-route'] as String;
            if (FirstInfoGate.defer(() =>
                navKey.currentState?.pushNamed(openRoute, arguments: data['arguments']))) {
              return;
            }
            navKey.currentState?.pushNamed(
              openRoute,
              arguments: data['arguments'],
            );
            return;
          }
          final message = RemoteNotificationModel.fromJson(
              data as Map<String, dynamic>);
          openMessageHandler(message);
        } catch (e) {
          Methods.printLog("❌ Failed to parse local notification payload: $e");
        }
      },
    );

    await localNotification
        .resolvePlatformSpecificImplementation<
            AndroidFlutterLocalNotificationsPlugin>()
        ?.createNotificationChannel(_androidChannel);

    Methods.printLog(
        "✅ Local notification channel '${_androidChannel.id}' created.");
  }

  Future<void> initPushNotification() async {
    Methods.printLog("🔧 Initializing push notifications...");
    PushKinds.collect(appModules);

    FirebaseMessaging.instance.getInitialMessage().then((message) {
      if (message != null) onLaunchedFromPush(message);
    });

    FirebaseMessaging.onMessageOpenedApp.listen(onOpenedFromBackground);

    FirebaseMessaging.onMessage.listen(onForegroundPush);

    if (!kIsWeb) {
      FirebaseMessaging.onBackgroundMessage(handleBackgroundMessage);
    }
    Methods.printLog("✅ Background message handler registered.");
  }

  /// The push that launched the app from the terminated state.
  @visibleForTesting
  void onLaunchedFromPush(RemoteMessage message) {
    Methods.printLog("📩 App opened from terminated state via push.");
    Methods.printLog("📦 Initial message data: ${message.data}");
    handlePushKind(message.data);

    // Dispatch as soon as the navigator is mounted instead of guessing with
    // a fixed 4s delay (too short on slow cold boot — message lost; too long
    // on fast boot — laggy). Readiness-gated retry handles both.
    final push = RemoteNotificationModel.fromJson(message.data);
    _dispatchWhenReady(push);

    final notifTitle = message.notification?.title?.trim();
    final title = notifTitle?.isNotEmpty == true ? notifTitle : push.title?.trim();

    Methods.printLog("📌 Initial notification title: $title");
  }

  /// A tap on a push the system showed while the app was in the background.
  @visibleForTesting
  void onOpenedFromBackground(RemoteMessage message) {
    Methods.printLog("🟡 App opened from background via push.");
    Methods.printLog("📦 onMessageOpenedApp data: ${message.data}");
    handlePushKind(message.data);

    openMessageHandler(RemoteNotificationModel.fromJson(message.data));
  }

  /// A push that arrives while the app is open: the kind owners hear it, and the person sees the in-app banner only
  /// (no system notification, or they would get two).
  @visibleForTesting
  void onForegroundPush(RemoteMessage message) {
    Methods.printLog("📥 Foreground push received. Raw data: ${message.data}");
    handlePushKind(message.data);
    PushKinds.notifyForeground(message.data);
    _showInAppNotice(message);
  }

  /// The notice over the open app: the picture, the title and the line, and a tap opens the notification itself. A feature whose screen is
  /// already open hides its own push.
  void _showInAppNotice(RemoteMessage message) {
    final notice = noticeFor(message);
    if (notice == null) return;
    AppNotice.show(
      navKey.currentContext,
      title: notice.title,
      body: notice.body,
      imageUrl: notice.imageUrl,
      onTap: () => openMessageHandler(notice.push),
    );
  }

  /// What the in-app notice for [message] shows, or null when the push has nothing to say or the screen it is about is already open.
  @visibleForTesting
  static PushNotice? noticeFor(RemoteMessage message) {
    final push = RemoteNotificationModel.fromJson(message.data);
    if (notificationRouteFor(push.type)?.alreadyOnScreen?.call(push.toJson()) == true) {
      return null;
    }
    final name = (message.notification?.title ?? push.title ?? '').trim();
    final line = (message.notification?.body ?? push.body ?? '').trim();
    if (name.isEmpty && line.isEmpty) return null;
    return (
      title: name,
      body: line,
      imageUrl: push.raw['image']?.toString() ?? '',
      push: push,
    );
  }

  /// Cancels every notification this app has in the shade under [tag]; returns how many. Both the ones this service
  /// showed and the ones the system drew from a push count.
  @visibleForTesting
  static Future<int> cancelMatching({
    required String tag,
    required Future<List<ActiveNotification>> Function() active,
    required Future<void> Function(int id, String tag) cancel,
  }) async {
    var cancelled = 0;
    for (final notification in await active()) {
      final id = notification.id;
      if (id == null || notification.tag != tag) continue;
      await cancel(id, tag);
      cancelled++;
    }
    return cancelled;
  }

  Future<void> cancelByTag(String tag) async {
    await cancelMatching(
      tag: tag,
      active: localNotification.getActiveNotifications,
      cancel: (id, tag) => localNotification.cancel(id, tag: tag),
    );
  }

  Future<void> initialize() async {
    // Firebase is optional: without an app there is no push, and the rest runs.
    if (Firebase.apps.isEmpty) {
      Methods.printLog('Push notifications are off: no Firebase app');
      await initLocalNotification();
      return;
    }
    if (kIsWeb && _firebaseVapidKey.isEmpty) {
      Methods.printLog(
          'Web push is off: no FIREBASE_VAPID_KEY at build time');
      await initPushNotification();
      return;
    }
    NotificationSettings settings = await firebaseMessaging.requestPermission(
      alert: true,
      announcement: true,
      badge: true,
      carPlay: false,
      criticalAlert: false,
      provisional: false,
      sound: true,
    );

    await firebaseMessaging.setForegroundNotificationPresentationOptions(
      alert: false,
      badge: true,
      sound: false,
    );

    if (settings.authorizationStatus == AuthorizationStatus.authorized) {
      Methods.printLog('✅ User granted notification permission');
    } else {
      Methods.printLog('❌ User declined or has not accepted permission');
    }

    listenTokenRefresh();
    unawaited(NotificationService.getToken());

    await initLocalNotification();
    await initPushNotification();
  }

  /// Fetches the current FCM token and registers it on the backend so pushes
  /// can be targeted to this device. The token is also sent at auth time
  /// (`notification_id`), but it can rotate mid-session — this keeps the backend
  /// in sync without requiring a re-login.
  ///
  /// FCM HYBRID: getting the token uses the NATIVE Firebase Messaging config
  /// (google-services.json / GoogleService-Info.plist), which is independent of
  /// the runtime/panel-driven Dart config. The POST below carries it into our
  /// backend. No-op for unauthenticated sessions (the endpoint is user-scoped)
  /// and best-effort — never throws into the caller.
  static final FcmTokenSync tokenSync = FcmTokenSync(
    isAuthenticated: () => AuthService().isAuthenticated,
    send: (fcmToken) async {
      if (!di.isRegistered<DioFactory>()) {
        throw StateError('DioFactory not registered');
      }
      final String deviceId = await di<DioFactory>().ensureDeviceId();
      await di<DioFactory>().post(
        EndPoints.updateNotificationId,
        data: {
          'notification_id': fcmToken,
          'device_token': deviceId,
        },
      );
      Methods.printLog("✅ FCM token registered on backend");
    },
    onError: (e, stack, reason) =>
        Methods.recordNonFatal(e, stack, reason: reason),
  );

  static StreamSubscription<String>? _tokenRefreshSub;

  /// Registers the current token (skipped when unauthenticated or unchanged).
  static Future<void> getToken({String source = 'init'}) {
    if (kIsWeb && _firebaseVapidKey.isEmpty) return Future<void>.value();
    return tokenSync.syncCurrent(
      () => FirebaseMessaging.instance
          .getToken(vapidKey: kIsWeb ? _firebaseVapidKey : null),
      source: source,
    );
  }

  /// Called when a new session starts (login / register / switch account):
  /// the memo is dropped so the token is re-registered for the new user.
  static Future<void> onSessionStarted() {
    tokenSync.resetSession();
    return getToken(source: 'login');
  }

  static void listenTokenRefresh() {
    _tokenRefreshSub ??= FirebaseMessaging.instance.onTokenRefresh.listen(
      (t) => unawaited(tokenSync.sync(t, source: 'refresh')),
      onError: (Object e, StackTrace s) => Methods.recordNonFatal(e, s,
          reason: 'fcm onTokenRefresh stream error'),
    );
  }

  Future<void> showProgressNotification(int progress, {String? title}) async {
    await NotificationService().flutterLocalNotificationsPlugin.show(
          122,
          title == null ? StringManager.notificationUploading.tr() : tr(title),
          StringManager.notificationUploadingProgress
              .tr(namedArgs: {'progress': '$progress'}),
          NotificationDetails(
            android: progressDetails(
              progress,
              channelDescription: StringManager.notificationUploadChannelDescription.tr(),
            ),
          ),
        );
  }

  /// The accent a local notification takes on Android: `primary` of the colours in force, or null (the system's own) while the
  /// phone holds none. A push the system draws itself (the app closed or in the background) takes its accent from the push.
  @visibleForTesting
  static Color? get accent => PanelColors.isLoaded ? ColorManager.role.primary : null;

  /// The Android half of the upload-progress notification.
  @visibleForTesting
  static AndroidNotificationDetails progressDetails(int progress, {String? channelDescription}) =>
      AndroidNotificationDetails(
        _channelId,
        _channelName,
        channelDescription: channelDescription,
        importance: Importance.high,
        priority: Priority.high,
        onlyAlertOnce: true,
        showProgress: true,
        maxProgress: 100,
        progress: progress,
        ongoing: true,
        color: accent,
      );

  /// The Android half of a notification whose tap opens a screen.
  @visibleForTesting
  static AndroidNotificationDetails openDetails({String? channelDescription}) => AndroidNotificationDetails(
        _channelId,
        _channelName,
        channelDescription: channelDescription,
        importance: Importance.high,
        priority: Priority.high,
        color: accent,
      );

  Future<void> cancelProgressNotification() async {
    await NotificationService().flutterLocalNotificationsPlugin.cancel(122);
  }

  /// A local notification whose tap opens [route] (with [arguments]).
  Future<void> showOpenNotification({
    required String title,
    required String body,
    required String route,
    Object? arguments,
    String? channelDescription,
  }) async {
    await flutterLocalNotificationsPlugin.show(
      123,
      title,
      body,
      NotificationDetails(
        android: openDetails(channelDescription: channelDescription),
        iOS: const DarwinNotificationDetails(
          presentAlert: true,
          presentBadge: true,
          presentSound: true,
        ),
      ),
      payload: jsonEncode({'open-route': route, 'arguments': arguments}),
    );
  }
}

// Top-level shims kept for existing call sites; delegate to the single
// channel-aware implementation on NotificationService (no duplicated channel id).
Future<void> showProgressNotification(int progress, {String? title}) =>
    NotificationService().showProgressNotification(progress, title: title);

Future<void> cancelProgressNotification() =>
    NotificationService().cancelProgressNotification();

/// A tapped or received push. The base keeps what it acts on itself (the type and the text); every other key the
/// server sent stays in [raw] for the feature that owns the push type to read, so the model names no feature field.
class RemoteNotificationModel {
  final String? type;
  final String? title;
  final String? body;

  /// The whole payload, in the one shape whichever way the server sent it (see [PushPayload]): the bare type, the keys of the data at
  /// the top level, `user` as a map.
  final Map<String, dynamic> raw;

  RemoteNotificationModel({
    this.type,
    this.title,
    this.body,
    this.raw = const {},
  });

  factory RemoteNotificationModel.fromJson(Map<String, dynamic> json) {
    Methods.printLog('RemoteNotificationModel $json');
    final payload = PushPayload.normalize(json);
    return RemoteNotificationModel(
      // The type keeps its real absence (null) instead of being coerced to '':
      // '' would defeat the type a feature infers for a push that names none.
      type: payload[PushPayload.typeKey] as String?,
      title: payload['title']?.toString() ?? '',
      body: payload['body']?.toString() ?? '',
      raw: payload,
    );
  }

  /// What a feature's push route reads: the payload as sent, over the base's own fields.
  Map<String, dynamic> toJson() => {
        ...raw,
        'type': type,
        'title': title,
        'body': body,
      };
}
