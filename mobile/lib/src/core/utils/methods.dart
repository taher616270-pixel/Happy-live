import 'package:general/src/core/base/places.dart';
import 'dart:async';
import 'package:general/src/core/services/notification/notification_service.dart';
import 'dart:convert';
import 'dart:developer';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:firebase_crashlytics/firebase_crashlytics.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_image_compress/flutter_image_compress.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/web_image_picker.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:path/path.dart' as path;
import 'package:path_provider/path_provider.dart';
import 'package:url_launcher/url_launcher.dart';

T parseValue<T>(
  dynamic value,
  T fallback, {
  T Function(dynamic)? customParser,
}) {
  if (value == null) return fallback;

  try {
    if (value is T) return value;

    if (customParser != null) {
      final parsed = customParser(value);
      return parsed;
    }

    // Primitive types
    if (T == int) {
      // AppNum reads "100000000000.00", 1.0e11 and 1e+10 too; a plain
      // int.tryParse turned every one of those into the fallback (0).
      return (AppNum.toInt64OrNull(value) ?? fallback) as T;
    } else if (T == double) {
      return (double.tryParse(value.toString()) ?? fallback) as T;
    } else if (T == bool) {
      final str = value.toString().toLowerCase();
      if (str == 'true' || str == '1') return true as T;
      if (str == 'false' || str == '0') return false as T;
      return fallback;
    } else if (T == String) {
      // Return fallback if value is an empty list or empty map
      if ((value is List && value.isEmpty) || (value is Map && value.isEmpty)) {
        return fallback;
      }
      // User-generated strings (names/bios/captions) can arrive with lone
      // UTF-16 surrogates (clients truncating emoji mid-pair), which abort
      // Flutter's native text layout ("string is not well-formed UTF-16") at
      // EVERY render site. parseValue<String> is the single choke point all
      // API-sourced strings pass through, so strip them here once; clean
      // strings are returned as-is with zero allocation.
      return value.toString().sanitizedForDisplay as T;
    }

    final jsonString = value is String ? value : jsonEncode(value);
    final decoded = jsonDecode(jsonString);

    if (T.toString() == 'List<String>') {
      if (decoded is List) {
        return decoded.map((e) => e.toString()).toList() as T;
      }
    } else if (T.toString() == 'List<int>') {
      if (decoded is List) {
        return decoded.map((e) => int.tryParse(e.toString()) ?? 0).toList()
            as T;
      }
    } else if (T.toString() == 'List<double>') {
      if (decoded is List) {
        return decoded.map((e) => double.tryParse(e.toString()) ?? 0.0).toList()
            as T;
      }
    } else if (T.toString() == 'List<bool>') {
      if (decoded is List) {
        return decoded.map((e) => e.toString().toLowerCase() == 'true').toList()
            as T;
      }
    } else if (T.toString() == 'Map<String, dynamic>') {
      if (decoded is Map<String, dynamic>) return decoded as T;
      if (decoded is Map) {
        return decoded.map((key, val) => MapEntry(key.toString(), val)) as T;
      }
    } else if (T.toString() == 'List<Map<String, dynamic>>') {
      if (decoded is Map) {
        return [decoded.map((k, v) => MapEntry(k.toString(), v))] as T;
      }
      if (decoded is List) {
        return decoded
            .whereType<Map>()
            .map((e) => e.map((k, v) => MapEntry(k.toString(), v)))
            .toList() as T;
      }
    }

    // Custom List<TModel> handling
    if (T.toString().startsWith('List<') &&
        T.toString() != 'List<String>' &&
        T.toString() != 'List<int>' &&
        T.toString() != 'List<double>' &&
        T.toString() != 'List<bool>' &&
        T.toString() != 'List<Map<String, dynamic>>') {
      if (customParser != null && decoded is List) {
        final list = decoded.map((e) => customParser(e)).toList();
        return list as T;
      }
    }
  } catch (e, s) {
    log('parseValue<$T> error: $e\n$s');
  }

  log('parseValue<$T> fallback: got ${value.runtimeType}, expected $T');
  return fallback;
}

class Methods {
  static final Methods _instance = Methods._internal();

  Methods._internal();

  factory Methods() => _instance;

  static void printLog(String message, {String name = ''}) {
    if (kDebugMode) log(message, name: name);
  }

  /// Records a caught, survivable error to Crashlytics as NON-fatal.
  /// Use for realtime exceptions and other recoverable failures that we handle gracefully — they
  /// must be observable without polluting the crash-free rate. Never throws.
  static void recordNonFatal(Object error, StackTrace stack, {String? reason}) {
    printLog('⚠️ Non-fatal: ${reason ?? ''} $error');
    if (kIsWeb) return; // no Crashlytics on web
    try {
      FirebaseCrashlytics.instance
          .recordError(error, stack, reason: reason, fatal: false);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'Methods.recordNonFatal');
      // Crashlytics not ready / disabled — swallow; logging above is enough.
    }
  }

  static bool isMe(String id) {
    return MyDataModel.getInstance().id.toString() == id;
  }

  /// The app's one short form (see [AppNum.compact]): rounds to one decimal
  /// (1250 is 1.3K). A figure that stays whole while small takes [AppNum.adaptive].
  static String formatCompactNumber(num number) => AppNum.compact(number);

  /// Converts a UTC date string to local time and formats it.
  /// Used for displaying `created_at` from API/legacy realtime events.
  static String utcToLocal(String dateStr, {String format = 'hh:mm:ss a'}) {
    if (dateStr.trim().isEmpty) return '';

    final date = parseUtcToLocal(dateStr);
    // An already-formatted local time-of-day (no date part, e.g. "02:30:45 PM") is returned untouched.
    if (date == null) return dateStr.trim();
    return DateFormat(format, AppLanguage.dateLocale).format(date);
  }

  /// A server `created_at` (UTC, with or without the zone) as a local time; null when it is empty, has no date
  /// part (already converted: converting again would shift it by the device offset twice) or cannot be read.
  static DateTime? parseUtcToLocal(String dateStr) {
    final trimmed = dateStr.trim();
    if (trimmed.isEmpty) return null;
    if (!(RegExp(r'\d{4}').hasMatch(trimmed) || trimmed.contains('-'))) return null;
    try {
      var date = DateTime.tryParse(trimmed) ??
          (trimmed.contains('AM') || trimmed.contains('PM')
              ? DateFormat('yyyy-MM-dd hh:mm:ss a', 'en_US').parse(trimmed)
              : DateFormat('yyyy-MM-dd HH:mm:ss').parse(trimmed));
      if (!date.isUtc) {
        date = DateTime.utc(date.year, date.month, date.day, date.hour, date.minute, date.second);
      }
      return date.toLocal();
    } catch (_) {
      return null;
    }
  }

  /// A server time asked for with the `tz` header: the server already moved it to the device zone and writes it with
  /// no zone mark ("2026-11-02 05:06:00"), so it is the device's own wall clock. [parseUtcToLocal] would read it as
  /// UTC and shift it by the device offset a second time. A string that carries a zone (`Z`, `+02:00`) is moved to
  /// local; empty or date-less text gives null.
  static DateTime? parseDeviceZoned(String dateStr) {
    final trimmed = dateStr.trim();
    if (trimmed.isEmpty || !RegExp(r'\d{4}-\d{2}-\d{2}').hasMatch(trimmed)) return null;
    final parsed = DateTime.tryParse(trimmed);
    if (parsed == null) return null;
    return parsed.isUtc ? parsed.toLocal() : parsed;
  }


  /// [parseDeviceZoned] drawn as text; a value with no date part is returned untouched, like [utcToLocal].
  static String deviceZonedToText(String dateStr, {String format = 'hh:mm:ss a'}) {
    if (dateStr.trim().isEmpty) return '';
    final date = parseDeviceZoned(dateStr);
    if (date == null) return dateStr.trim();
    return DateFormat(format, AppLanguage.dateLocale).format(date);
  }

  static bool _isPickerActive = false;
  static DateTime? _pickerActiveSince;

  /// Guarded image picker. The native image_picker plugin throws
  /// PlatformException(already_active) when [pickImage] is invoked while a
  /// previous pick is still in flight (rapid double taps). This serializes
  /// access so a second concurrent call returns null instead of crashing.
  static Future<XFile?> pickImageSafely(
    ImagePicker picker, {
    required ImageSource source,
    int? imageQuality,
  }) async {
    // A pick whose chooser never reported back (dropped click, dismissal
    // with no change/cancel) must not lock picking for the whole session:
    // a chooser still open is modal, so a tap reaching here minutes later
    // means the earlier pick is dead, not in flight.
    // On the web a repeat tap must reach pickWebImage, which re-clicks
    // the pending input: turning it away here is what made a dropped
    // first click look like a dead cover image for two minutes.
    if (!kIsWeb &&
        _isPickerActive &&
        _pickerActiveSince != null &&
        DateTime.now().difference(_pickerActiveSince!) <
            const Duration(minutes: 2)) {
      return null;
    }
    _isPickerActive = true;
    _pickerActiveSince = DateTime.now();
    try {
      // On the web the plugin's own input is clicked after the options sheet
      // closes and the browser drops it: pick through a page input instead.
      if (kIsWeb) return await pickWebImage(camera: source == ImageSource.camera);
      return await picker.pickImage(source: source, imageQuality: imageQuality);
    } on PlatformException catch (e) {
      // A platform-side picker is already open (e.g. double tap raced the
      // flag, or a non-guarded native sheet): ignore instead of crashing.
      if (e.code == 'already_active') return null;
      rethrow;
    } finally {
      _isPickerActive = false;
      _pickerActiveSince = null;
    }
  }

  Future<XFile> compressFile({
    required XFile? xFile,
    int quality = 70,
  }) async {
    if (xFile == null) throw Exception("File is null");
    // The browser has no file system paths to compress between, and the
    // server refuses a photo over 5 MB: shrink it in memory instead, the
    // way the native path compresses to JPEG. A phone photo sent as-is
    // came back as a bare validation error on the sign-up form.
    if (kIsWeb) {
      final bytes = await xFile.readAsBytes();
      // A phone photo can also arrive as HEIC, which the server's type
      // check refuses whatever its size, so convert those too, not only
      // the oversized ones.
      final ext = path.extension(xFile.name).toLowerCase();
      final serverType = const ['.jpg', '.jpeg', '.png', '.webp', '.gif']
          .contains(ext);
      if (serverType && bytes.length <= 4 * 1024 * 1024) return xFile;
      // One shrink to 1024 wide is not always enough: re-encoded as PNG a
      // detailed photo can still pass the server's 5 MB refusal, and the
      // sign-up form then shows only a bare validation error. Keep
      // shrinking until the result is safely under it.
      for (final width in const [1024, 768, 512, 384, 256]) {
        try {
          final codec =
              await ui.instantiateImageCodec(bytes, targetWidth: width);
          final frame = await codec.getNextFrame();
          final data =
              await frame.image.toByteData(format: ui.ImageByteFormat.png);
          if (data == null) continue;
          final out = data.buffer.asUint8List();
          if (out.length <= 4 * 1024 * 1024 || width == 256) {
            return XFile.fromData(out,
                name: 'photo.png', mimeType: 'image/png');
          }
        } catch (_) {
          // The browser could not decode it (a HEIC outside Safari):
          // send the original rather than lose the photo entirely.
          return xFile;
        }
      }
      return xFile;
    }

    final originalPath = xFile.path;
    final file = File(originalPath);

    log("image before compressed -----> ${(file.lengthSync() / (1024 * 1024)).toStringAsFixed(2)} MB");

    final dir = await getTemporaryDirectory();

    final targetPath = path.join(
      dir.path,
      "compressed_${path.basenameWithoutExtension(originalPath)}.jpg",
    );

    final compressedFile = await FlutterImageCompress.compressAndGetFile(
      originalPath,
      targetPath,
      quality: quality,
      format: CompressFormat.jpeg,
    );

    if (compressedFile == null) throw Exception("Compression failed");

    log("image after compressed ------> ${(File(compressedFile.path).lengthSync() / (1024 * 1024)).toStringAsFixed(2)} MB");

    return XFile(compressedFile.path);
  }

  /// Whether some feature answers `user.open`; when none does, a row that would open a profile is not tappable.
  static bool get canOpenUserProfile => Places.entries('user.open').isNotEmpty;

  /// Opens a user's profile (`user.open`, filled by the profile); nothing happens when the app has no profile.
  Future<void> userProfileNavigator({
    required BuildContext context,
    String? userId,
    UserEntity? user_,
    bool isPushAndRemoveUntil = false,
    Map<String, Object?> extras = const <String, Object?>{},
  }) async {
    await Places.call('user.open', {
      'context': context,
      'userId': userId,
      'user': user_,
      'replace': isPushAndRemoveUntil,
      'extras': extras,
    });
  }

  static String getLang() {
    return AppLanguage.code;
  }

  void showWarningGifDialog() {
    try {
      final context = navKey.currentContext;
      if (context == null) return;
      AppDialog.open(
        context: context,
        builder: (_) {
          return AppDialog.animated(
            title: StringManager.warningGif.tr(),
            isUpdateDialog: false,
            description: StringManager.subtitleGif.tr(),
            onTap: () {
              if (context.mounted) Navigator.pop(context);
            },
          );
        },
      );
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'Methods.showWarningGifDialog'); }
  }

  static Future<void> saveUserToken({String? token_}) async {
    // Single chokepoint for login / switch-account / register: a NEW session's
    // token is being set here. Purge the persistent HTTP cache so the incoming
    // session never reads catalog/bootstrap entries written under the previous
    // session's token (defense-in-depth alongside the per-user cache key in
    // DioFactory). Done BEFORE writing the new token so the purge runs while the
    // storage is still in the old/anon scope; fire-and-forget — never blocks login.
    DioFactory.clearHttpCache();
    // Primary session token lives in the OS Keystore/Keychain, not
    // plain Hive. The in-memory cache is updated synchronously inside
    // savePrimaryToken, so getUserToken() below stays synchronous.
    await SecureTokenStore.savePrimaryToken(token_ ?? "");
    // New session — register this device's FCM token for it.
    if ((token_ ?? '').isNotEmpty && token_ != 'no_token') {
      unawaited(NotificationService.onSessionStarted());
    }
  }

  static String getUserToken() {
    return SecureTokenStore.getCachedPrimaryToken() ?? "";
  }

  String convertNumerals(String input, {bool? toEnglish = false}) {
    const arabicToEnglishDigits = {
      '٠': '0',
      '١': '1',
      '٢': '2',
      '٣': '3',
      '٤': '4',
      '٥': '5',
      '٦': '6',
      '٧': '7',
      '٨': '8',
      '٩': '9'
    };

    const englishToArabicDigits = {
      '0': '٠',
      '1': '١',
      '2': '٢',
      '3': '٣',
      '4': '٤',
      '5': '٥',
      '6': '٦',
      '7': '٧',
      '8': '٨',
      '9': '٩'
    };

    final mapping =
        (toEnglish ?? false) ? arabicToEnglishDigits : englishToArabicDigits;

    return input.split('').map((char) {
      return mapping[char] ?? char;
    }).join('');
  }

  Future<File> getImageFileFromNetwork(String imageUrl) async {
    // downloadDio: shared instance with proper timeouts (a bare Dio() here had
    // none, so a dead connection hung forever).
    final response = await DioFactory.downloadBytes(imageUrl);
    final dir = await getTemporaryDirectory();
    // Unique per call: the old fixed 'image.png' name made two concurrent
    // callers overwrite each other's file (last writer wins for BOTH).
    final filename =
        '${dir.path}/net_image_${DateTime.now().microsecondsSinceEpoch}.png';

    final file = File(filename);
    await file.writeAsBytes(response.data!);
    return file;
  }

  static Future<void> saveLanguageScreen() async {
    final hive = HiveManager();

    await hive.saveData<bool>(
        KeysManager.USER_BOX, KeysManager.IS_SKIPPED_LANGUAGE_KEY, true);
  }

  static bool getLanguageScreen() {
    final hive = HiveManager();
    return hive.getData<bool>(
            KeysManager.USER_BOX, KeysManager.IS_SKIPPED_LANGUAGE_KEY) ??
        false;
  }

  static Future<void> openUrl(String urlLink) async {
    await safeLaunchUrl(urlLink);
  }

  /// Safely launches a URL. Verifies a handler exists and swallows any
  /// PlatformException (e.g. ACTIVITY_NOT_FOUND when no app/browser/mail
  /// client can handle the intent) so a missing handler never crashes the app.
  /// Only web, mail and phone links open; any other scheme is refused.
  static const _launchableSchemes = {'https', 'http', 'mailto', 'tel'};

  static Future<bool> safeLaunchUrl(
    String urlLink, {
    LaunchMode mode = LaunchMode.platformDefault,
  }) async {
    try {
      final uri = Uri.parse(urlLink.trim());
      if (!_launchableSchemes.contains(uri.scheme.toLowerCase())) return false;
      if (await canLaunchUrl(uri)) {
        return await launchUrl(uri, mode: mode);
      }
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'Methods.safeLaunchUrl'); }
    return false;
  }

  /// Registers the current user with Crashlytics so crashes can be traced to a
  /// specific account. Uses the DB id as the identifier and stores the in-app
  /// ID the screens show (the number users actually know) as a searchable custom key.
  static void identifyUserForCrashlytics() {
    if (kIsWeb) return; // no Crashlytics on web
    try {
      final user = MyDataModel.getInstance();
      final id = user.id;
      if (id == null || id == 0) return;
      FirebaseCrashlytics.instance.setUserIdentifier(id.toString());
      FirebaseCrashlytics.instance
          .setCustomKey('shown_id', PublicIds.shown(user.extras, id));
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'Methods.identifyUserForCrashlytics'); }
  }

  /// Records a breadcrumb in Crashlytics so the lead-up to a crash can be
  /// reconstructed. Wrapped in try/catch so logging never throws.
  static void logBreadcrumb(String message) {
    if (kIsWeb) return; // no Crashlytics on web
    try {
      FirebaseCrashlytics.instance.log(message);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'Methods.logBreadcrumb'); }
  }

  /// Parses an admin-supplied hex color safely. Never throws.
  /// Accepts `#RRGGBB`, `RRGGBB`, `#AARRGGBB`, `AARRGGBB`, `0xRRGGBB`,
  /// `0xAARRGGBB` (case-insensitive, surrounding spaces tolerated).
  /// Returns null for empty/invalid input so call sites can fall back to a
  /// sensible default instead of crashing or rendering white on bad data.
  static Color? safeHexColor(String? hexColor) {
    if (hexColor == null) return null;
    var hex = hexColor.trim();
    if (hex.isEmpty) return null;
    if (hex.startsWith('#')) hex = hex.substring(1);
    if (hex.startsWith('0x') || hex.startsWith('0X')) hex = hex.substring(2);
    if (hex.length == 6) hex = 'ff$hex';
    if (hex.length != 8) return null;
    final value = int.tryParse(hex, radix: 16);
    return value == null ? null : Color(value);
  }

  static Future<void> safeSubscribeToTopic() async {
    const String topic = "system_notifications_topic";
    try {
      await FirebaseMessaging.instance.subscribeToTopic(topic);
      Methods.printLog('✅ Subscribed to $topic');
    } catch (e) {
      if (e.toString().contains('SERVICE_NOT_AVAILABLE')) {
        Methods.printLog('⚠️ Network issue, will retry later');
        Future.delayed(
            const Duration(seconds: 10), () => safeSubscribeToTopic());
      } else {
        Methods.printLog('❌ Subscription error: $e');
      }
    }
  }

  static Future<String> getLocalPath() async {
    if (kIsWeb) return ''; // no documents directory in the browser
    final directory = await getApplicationDocumentsDirectory();
    return directory.path;
  }

  static String? safeText(String? value) {
    if (value == null || value.trim().isEmpty) {
      return null;
    }
    return value;
  }

  static List<BoxShadow> shadow(
    BuildContext context,
  ) {
    return [
      BoxShadow(
        color: AppRole.shadow(0.05),
        blurRadius: 3,
        offset: const Offset(0, -1),
        spreadRadius: -2,
      ),
      BoxShadow(
        color: AppRole.shadow(0.08),
        blurRadius: 5,
        offset: const Offset(0, 2),
        spreadRadius: -1,
      ),
    ];
  }
}

/// Centralized, crash-safe access to the global [navKey].
///
/// The navigator backing [navKey] is null before the first frame is mounted
/// and after the root navigator is torn down. Async callbacks (deep links,
/// realtime events, post-init flows) frequently fire in those windows, so any
/// bare `navKey.currentContext!` / `navKey.currentState!` is a latent crash
/// ("Null check operator used on null value"). Use these helpers — they read
/// the navigator via `?.` and degrade gracefully (no-op / null) when it is not
/// available, instead of throwing.
abstract final class SafeNavigator {
  /// The current root [BuildContext], or null if the navigator is not mounted.
  static BuildContext? get context => navKey.currentState?.context;

  /// The current root [NavigatorState], or null if not mounted.
  static NavigatorState? get state => navKey.currentState;

  /// Pushes a named route if the navigator is available, otherwise no-ops.
  static Future<T?>? pushNamed<T>(String routeName, {Object? arguments}) {
    final nav = navKey.currentState;
    if (nav == null) return null;
    return nav.pushNamed<T>(routeName, arguments: arguments);
  }

  /// Pops the top route if the navigator is available and can pop.
  static void pop<T>([T? result]) {
    final nav = navKey.currentState;
    if (nav == null || !nav.canPop()) return;
    nav.pop<T>(result);
  }

}
