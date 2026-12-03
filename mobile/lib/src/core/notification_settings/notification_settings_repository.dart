import 'package:equatable/equatable.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:general/src/core/network/dio_factory.dart';

/// The two channels a user controls per type: the notification inbox (with the
/// phone alert) and email. The wire names are the server's.
enum NotificationChannel {
  inApp('in_app'),
  email('email');

  const NotificationChannel(this.wire);

  final String wire;
}

/// One kind of notification the user can steer. The server owns the list and
/// the text: label and description come already translated, so the app
/// carries no type names of its own.
class NotificationTypeSetting extends Equatable {
  const NotificationTypeSetting({
    required this.key,
    required this.label,
    required this.description,
    required this.mandatory,
    required this.inApp,
    required this.email,
  });

  final String key;
  final String label;
  final String description;

  /// The in-app switch of a mandatory type cannot be turned off.
  final bool mandatory;
  final bool inApp;
  final bool email;

  bool valueOf(NotificationChannel channel) =>
      channel == NotificationChannel.inApp ? inApp : email;

  NotificationTypeSetting withChannel(NotificationChannel channel, bool value) =>
      NotificationTypeSetting(
        key: key,
        label: label,
        description: description,
        mandatory: mandatory,
        inApp: channel == NotificationChannel.inApp ? value : inApp,
        email: channel == NotificationChannel.email ? value : email,
      );

  @override
  List<Object?> get props =>
      [key, label, description, mandatory, inApp, email];
}

/// The types of one feature, in the server's order.
class NotificationSettingsGroup extends Equatable {
  const NotificationSettingsGroup({
    required this.group,
    required this.label,
    required this.types,
  });

  final String group;
  final String label;
  final List<NotificationTypeSetting> types;

  @override
  List<Object?> get props => [group, label, types];
}

class NotificationSettings extends Equatable {
  const NotificationSettings({
    this.emailConfigured = false,
    this.email,
    this.groups = const [],
    bool? emailAvailable,
  }) : _emailAvailable = emailAvailable;

  final bool? _emailAvailable;

  /// The server can send mail at all.
  final bool emailConfigured;

  /// The account's address, masked; null when the account has none.
  final String? email;
  final List<NotificationSettingsGroup> groups;

  /// Both the server and the account can do email: the switch is shown.
  bool get emailAvailable => _emailAvailable ?? (emailConfigured && email != null);

  NotificationTypeSetting? type(String key) {
    for (final g in groups) {
      for (final t in g.types) {
        if (t.key == key) return t;
      }
    }
    return null;
  }

  NotificationSettings withChannel(
          String key, NotificationChannel channel, bool value) =>
      NotificationSettings(
        emailConfigured: emailConfigured,
        email: email,
        emailAvailable: _emailAvailable,
        groups: [
          for (final g in groups)
            NotificationSettingsGroup(
              group: g.group,
              label: g.label,
              types: [
                for (final t in g.types)
                  t.key == key ? t.withChannel(channel, value) : t,
              ],
            ),
        ],
      );

  @override
  List<Object?> get props => [emailConfigured, email, groups, _emailAvailable];
}

/// Reads `data` of GET/PUT /api/notifications/settings. A malformed group or
/// type is skipped, never fatal: a newer server may add fields or shapes this
/// build does not know.
NotificationSettings parseNotificationSettings(Object? body) {
  final data = body is Map ? body['data'] : null;
  if (data is! Map) return const NotificationSettings();
  final groups = data['groups'];
  final out = <NotificationSettingsGroup>[];
  for (final g in (groups is List ? groups : const [])) {
    if (g is! Map || g['key'] is! String) continue;
    final types = <NotificationTypeSetting>[];
    for (final t in (g['types'] is List ? g['types'] as List : const [])) {
      if (t is! Map ||
          t['key'] is! String ||
          t['in_app'] is! bool ||
          t['email'] is! bool) {
        continue;
      }
      final label = t['label'];
      final description = t['description'];
      types.add(NotificationTypeSetting(
        key: t['key'] as String,
        label: label is String && label.isNotEmpty ? label : t['key'] as String,
        description: description is String ? description : '',
        mandatory: t['mandatory'] == true,
        inApp: t['in_app'] as bool,
        email: t['email'] as bool,
      ));
    }
    if (types.isEmpty) continue;
    final label = g['label'];
    out.add(NotificationSettingsGroup(
      group: g['key'] as String,
      label: label is String && label.isNotEmpty ? label : g['key'] as String,
      types: List.unmodifiable(types),
    ));
  }
  final email = data['email'];
  return NotificationSettings(
    emailConfigured: data['email_configured'] == true,
    email: email is String && email.isNotEmpty ? email : null,
    groups: List.unmodifiable(out),
    emailAvailable: data['email_available'] is bool ? data['email_available'] as bool : null,
  );
}

abstract class NotificationSettingsRepository {
  Future<NotificationSettings> fetch();

  /// Sets one switch. Returns the state the server holds after saving; throws
  /// when the server refuses (422) or cannot be reached, and the switch must
  /// go back.
  Future<NotificationSettings> setChannel(
      String type, NotificationChannel channel, bool enabled);
}

class ApiNotificationSettingsRepository
    implements NotificationSettingsRepository {
  ApiNotificationSettingsRepository([DioFactory? dio])
      : _dio = dio ?? DioFactory();

  final DioFactory _dio;

  @override
  Future<NotificationSettings> fetch() async {
    final response = await _dio.get(EndPoints.notificationSettings);
    return parseNotificationSettings(response.data);
  }

  @override
  Future<NotificationSettings> setChannel(
      String type, NotificationChannel channel, bool enabled) async {
    final response = await _dio.put(EndPoints.notificationSettings,
        data: {'type': type, 'channel': channel.wire, 'enabled': enabled});
    return parseNotificationSettings(response.data);
  }
}
