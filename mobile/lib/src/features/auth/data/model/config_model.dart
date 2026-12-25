import 'dart:convert';

import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/network/server_message.dart';

class ConfigModel extends Equatable {
  final bool? isAuth;
  final bool? isForce;

  /// The update dialog's wording from the panel (`update_notice`); null keeps
  /// the app's own text.
  final ServerNotice? updateNotice;
  final bool? isLastVersion;
  /// The names of the caches the server marked stale (`cache_update`): the
  /// module that owns a cache reads its own name; the base knows none.
  final Set<String> staleCaches;
  final bool? isColorUpdated;
  final bool? isBackgroundUpdated;
  final String? appURL;


  /// `login_background_video` — the login screen's background video as a full
  /// URL, null when the panel has none (or the server is older); and its
  /// `login_background_video_version`, which changes when the file is replaced.
  final String? loginBackgroundVideo;
  final int? loginBackgroundVideoVersion;

  /// `loading_animation_url` — the loading animation the panel picked; empty = the plain spinner.
  final String loadingAnimationUrl;

  final bool? isDarkModeEnabled;
  final bool? isBodyThemeEnabled;
  final BackgroundBodyThemeModel? backgroundBodyTheme;

  const ConfigModel({
    this.isBackgroundUpdated,
    this.isForce,
    this.updateNotice,
    this.isAuth,
    this.staleCaches = const {},
    this.isLastVersion,
    this.isColorUpdated,
    this.appURL,
    this.loginBackgroundVideo,
    this.loginBackgroundVideoVersion,
    this.loadingAnimationUrl = '',
    this.isDarkModeEnabled = false,
    this.isBodyThemeEnabled = false,
    this.backgroundBodyTheme,
  });

  /// A nested object of the answer, or an empty one when the server did not send it:
  /// a server without a feature leaves its keys out, and
  /// that is "off", never a crash on the splash.
  static Map<String, dynamic> _object(dynamic value) =>
      value is Map<String, dynamic> ? value : const <String, dynamic>{};

  factory ConfigModel.fromJson(Map<String, dynamic> json) {
    final cache = _object(json['cache_update']);
    // Panel-set values a feature wants on every screen are delivered on this
    // cold-start check, to whichever feature registered for the key. A missing
    // key (old server) leaves that feature's current values untouched.
    PayloadKeys.deliver(json);
    SupportContact.applyFromJson(json['support']);
    // Which features the server has switched on (absent = open). Same shape of
    // side effect as the line above: the table is global state.
    AppFeatures.applyFromJson(json['features']);
    // Keep the table on the phone: the next cold start restores it before
    // the server answers, so a waking server never hides installed tabs.
    if (json['features'] is Map) {
      HiveManager().saveData(KeysManager.USER_BOX,
          KeysManager.FEATURES_TABLE_KEY, jsonEncode(json['features']));
    }

    return ConfigModel(
      isAuth: parseValue<bool>(json['is_auth'], false),
      isForce: parseValue<bool>(json['is_force'], false),
      updateNotice: ServerNotice.fromJson(json['update_notice']),

      isLastVersion: parseValue<bool>(json['is_last_version'], false),

      /// cache
      staleCaches: {
        for (final entry in cache.entries)
          if (parseValue<bool>(entry.value, false)) entry.key,
      },

      /////
      isColorUpdated:
          parseValue<bool>(cache['color_time'], false),
      isBackgroundUpdated:
          parseValue<bool>(cache['background'], false),
      appURL: parseValue<String>(json['app_url'], ""),
      loginBackgroundVideo: json['login_background_video'] is String
          ? json['login_background_video'] as String
          : null,
      loginBackgroundVideoVersion: json['login_background_video_version'] is num
          ? (json['login_background_video_version'] as num).toInt()
          : null,
      loadingAnimationUrl:
          parseValue<String>(json['loading_animation_url'], '').trim(),
      isDarkModeEnabled:
          parseValue<bool>(json['is_dark_mode_enabled'], false),
      isBodyThemeEnabled:
          parseValue<bool>(json['is_body_theme_enabled'], false),
      backgroundBodyTheme: json['background_body_theme'] is Map<String, dynamic>
          ? BackgroundBodyThemeModel.fromJson(
              json['background_body_theme'] as Map<String, dynamic>)
          : null,
    );
  }

  @override
  List<Object?> get props => [
        isAuth,
        isLastVersion,
        isForce,
        updateNotice,
        staleCaches,
        isColorUpdated,
        isBackgroundUpdated,
        appURL,
        loadingAnimationUrl,
        loginBackgroundVideo,
        loginBackgroundVideoVersion,
        isDarkModeEnabled,
        isBodyThemeEnabled,
        backgroundBodyTheme,
      ];
}

class BackgroundBodyThemeModel extends Equatable {
  final String? type;
  final String? gradientOne;
  final String? gradientTwo;
  final String? gradientThree;
  final String? image;

  const BackgroundBodyThemeModel({
    this.type,
    this.gradientOne,
    this.gradientTwo,
    this.gradientThree,
    this.image,
  });

  factory BackgroundBodyThemeModel.fromJson(Map<String, dynamic> json) {
    return BackgroundBodyThemeModel(
      type: parseValue<String>(json['type'], ''),
      gradientOne: parseValue<String>(json['gradient_one'], ''),
      gradientTwo: parseValue<String>(json['gradient_two'], ''),
      gradientThree: parseValue<String>(json['gradient_three'], ''),
      image: parseValue<String>(json['image'], ''),
    );
  }

  @override
  List<Object?> get props =>
      [type, gradientOne, gradientTwo, gradientThree, image];
}

class ConfigModelBody {
  final String appVersion;
  final String devicePlatform;

  const ConfigModelBody({
    required this.appVersion,
    required this.devicePlatform,
  });
}
