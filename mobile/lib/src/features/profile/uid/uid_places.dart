import 'package:flutter/material.dart';

import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/public_id.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart' show ColorManager;

/// The user's public number: the server sends it as `uid` next to the account `id`. The profile names users by it (own
/// page, lists, chat) and calls it UID. The account `id` is never drawn next to it.
const userUidField = UserField<String>('uid', UserParsers.text);

/// What the profile puts in the base's public-id place: the identity a user is named by, and the line drawn under the name.
final PlaceEntry userUidEntry = PlaceEntry(id: 'uid', feature: 'profile', data: {
  'identity': (UserExtras extras) => userUidField.of(extras) ?? '',
  'line': (PublicIdLine line) {
    final uid = userUidField.of(line.extras) ?? '';
    if (uid.isEmpty || uid != line.value) return null;
    return Text(
      'UID: $uid', // i18n-ok: UID is a fixed English term in every language (owner decision, glossary)
      style: line.lineStyle.copyWith(color: line.plainColor ?? ColorManager.secondaryText),
    );
  },
});
