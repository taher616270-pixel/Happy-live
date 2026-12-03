import 'package:flutter/widgets.dart';

/// How the profile's edit screen draws one row, handed to the features that fill the `profile.edit_rows` place.
typedef EditRowBuilder = Widget Function({
  required String title,
  required String subtitle,
  required bool isFlagIcon,
  required Future<void> Function() onTap,
});
