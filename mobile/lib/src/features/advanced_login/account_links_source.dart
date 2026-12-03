import 'package:flutter/material.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/features/advanced_login/account_binding_end_points.dart';
import 'package:general/src/features/advanced_login/advanced_login_strings.dart';

/// Reads `GET account/links`: how the signed-in account signs in and what else it can be linked to. The server answers for the caller only.
class AccountLinksDataSource {
  AccountLinksDataSource({required this.dio});

  final DioFactory dio;

  /// Null when the server cannot answer (offline, an older server without the route): the screen then uses what the profile holds.
  Future<AccountLinks?> load() async {
    try {
      final response = await dio.get(AccountBindingEndPoints.links);
      final data = response.data['data'];
      return data is Map<String, dynamic> ? AccountLinks.fromJson(data) : null;
    } catch (_) {
      return null;
    }
  }

  /// Whether the account already holds a password, as the server says; null when it cannot say (offline, a server that does not send it).
  Future<bool?> passwordIsSet() async {
    try {
      final response = await dio.get(AccountBindingEndPoints.links);
      final password = (response.data['data'] as Map?)?['password'];
      final isSet = password is Map ? password['set'] : null;
      return isSet is bool ? isSet : null;
    } catch (_) {
      return null;
    }
  }
}

/// The names the server's `account/links` answer files the masked email and number under: `email`, and the type of the phone sign-in
/// (the phone add-on owns it as `phoneLoginMethodId`, which this feature may not import; a test pins that the two agree).
const String accountLinksEmailName = 'email';
const String accountLinksPhoneName = 'phone_pass';

/// What this feature adds to the account settings: the "your account is linked to" lines and the words of the link sheet.
final AccountLinksSource advancedLoginAccountLinks = AccountLinksSource(
  id: 'advanced_login',
  order: 10,
  feature: 'advanced_login',
  sectionTitleKey: AdvancedLoginStrings.linkedTo,
  linkTitleKey: AdvancedLoginStrings.linkAnother,
  load: () => di<AccountLinksDataSource>().load(),
  identityRows: (links) {
    final email = links.hintOf(accountLinksEmailName);
    final phone = links.hintOf(accountLinksPhoneName);
    return [
      if (email != null) AccountIdentityRow(titleKey: AdvancedLoginStrings.email, hint: email, icon: Icons.mail_outline_rounded),
      if (phone != null) AccountIdentityRow(titleKey: AdvancedLoginStrings.phoneNumber, hint: phone, icon: Icons.phone_outlined),
    ];
  },
);
