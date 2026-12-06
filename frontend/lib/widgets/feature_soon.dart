import 'package:flutter/material.dart';

import 'centered_notification.dart';

/// Shown by every TGParty button that has no Happy Live server feature behind it yet.
void showFeatureSoon(BuildContext context, {String? name}) {
  showCenteredNotification(
    context,
    SnackBar(
      content: Text(name == null || name.isEmpty ? 'جاري تفعيل الميزة' : 'جاري تفعيل ميزة $name'),
      behavior: SnackBarBehavior.floating,
    ),
  );
}
