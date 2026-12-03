import 'dart:async';

import 'package:general/src/features/chats/chats_end_points.dart';
import 'package:dio/dio.dart';
import 'package:flutter_contacts/flutter_contacts.dart';
import 'package:general/src/core/network/dio_factory.dart';

class DiscoveredContact {
  const DiscoveredContact({
    required this.userId,
    required this.name,
    required this.avatar,
  });

  final int userId;
  final String name;
  final String avatar;
}

class UnregisteredContact {
  const UnregisteredContact({required this.name, required this.phone});

  final String name;
  final String phone;
}

class ContactDiscoveryResult {
  const ContactDiscoveryResult({
    required this.registered,
    required this.unregistered,
  });

  final List<DiscoveredContact> registered;
  final List<UnregisteredContact> unregistered;

  bool get isEmpty => registered.isEmpty && unregistered.isEmpty;
}

class ContactsPermissionDenied implements Exception {}

enum ContactsFailure { timeout, offline, server, unknown }

class ContactsDiscoveryException implements Exception {
  const ContactsDiscoveryException(this.failure);

  final ContactsFailure failure;

  static ContactsDiscoveryException from(Object error) {
    if (error is TimeoutException) return const ContactsDiscoveryException(ContactsFailure.timeout);
    if (error is DioException) {
      switch (error.type) {
        case DioExceptionType.connectionTimeout:
        case DioExceptionType.sendTimeout:
        case DioExceptionType.receiveTimeout:
          return const ContactsDiscoveryException(ContactsFailure.timeout);
        case DioExceptionType.connectionError:
          return const ContactsDiscoveryException(ContactsFailure.offline);
        default:
          if (error.response != null) {
            return const ContactsDiscoveryException(ContactsFailure.server);
          }
      }
    }
    return const ContactsDiscoveryException(ContactsFailure.unknown);
  }
}

class ContactDiscoveryService {
  ContactDiscoveryService(this._dio, {this.overallLimit = const Duration(minutes: 2)});

  final DioFactory _dio;

  final Duration overallLimit;

  static const int batchSize = 500;

  static const double readShare = 0.1;

  static String? phoneKey(String number) {
    final digits = number.replaceAll(RegExp(r'\D'), '');
    if (digits.length < 7) return null;
    return digits.length >= 10 ? digits.substring(digits.length - 10) : digits;
  }

  Future<ContactDiscoveryResult> discover({void Function(double progress)? onProgress}) async {
    final granted = await FlutterContacts.requestPermission(readonly: true);
    if (!granted) throw ContactsPermissionDenied();

    onProgress?.call(0);
    final contacts = await FlutterContacts.getContacts(withProperties: true);
    onProgress?.call(readShare);

    final nameByKey = <String, String>{};
    final phoneByKey = <String, String>{};
    for (final c in contacts) {
      for (final phone in c.phones) {
        final key = phoneKey(phone.number);
        if (key == null) continue;
        nameByKey.putIfAbsent(key, () => c.displayName);
        phoneByKey.putIfAbsent(key, () => phone.number);
      }
    }
    if (nameByKey.isEmpty) {
      onProgress?.call(1);
      return const ContactDiscoveryResult(registered: [], unregistered: []);
    }

    final keys = nameByKey.keys.toList();
    final matchList = <Map>[];
    try {
      await () async {
        for (var i = 0; i < keys.length; i += batchSize) {
          final end = (i + batchSize < keys.length) ? i + batchSize : keys.length;
          final response = await _dio.post(ChatsEndPoints.contactsMatch, data: {'phones': keys.sublist(i, end)});
          final body = response.data;
          final list = (body is Map ? body['data'] : body);
          if (list is List) {
            for (final e in list) {
              if (e is Map) matchList.add(e);
            }
          }
          onProgress?.call(readShare + (1 - readShare) * end / keys.length);
        }
      }()
          .timeout(overallLimit);
    } catch (e) {
      throw ContactsDiscoveryException.from(e);
    }

    final registered = <DiscoveredContact>[];
    final seenUsers = <int>{};
    final matchedKeys = <String>{};
    for (final e in matchList) {
      final key = e['phone_key']?.toString() ?? '';
      if (key.isNotEmpty) matchedKeys.add(key);
      final userId = int.tryParse('${e['id']}') ?? 0;
      if (userId <= 0 || !seenUsers.add(userId)) continue;
      registered.add(DiscoveredContact(
        userId: userId,
        name: nameByKey[key] ?? (e['name']?.toString() ?? ''),
        avatar: e['avatar']?.toString() ?? '',
      ));
    }

    final unregistered = <UnregisteredContact>[];
    for (final entry in nameByKey.entries) {
      if (matchedKeys.contains(entry.key)) continue;
      final name = entry.value.trim();
      if (name.isEmpty) continue;
      unregistered.add(
        UnregisteredContact(name: name, phone: phoneByKey[entry.key] ?? ''),
      );
    }
    unregistered.sort(
      (a, b) => a.name.toLowerCase().compareTo(b.name.toLowerCase()),
    );

    return ContactDiscoveryResult(
      registered: registered,
      unregistered: unregistered,
    );
  }
}
