import 'package:flutter/material.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/core/ui/app_toast.dart';
import 'package:general/src/core/ui/color_manager.dart';

/// The single answer for a TGParty control whose Happy Live feature is not connected yet.
void showFeaturePending(BuildContext context) {
  AppToast.info(context, StringManager.featurePending);
}

/// Keeps a bottom-bar destination useful without calling an unavailable feature's
/// repositories, realtime channels, or callbacks.
class FeaturePendingPage extends StatelessWidget {
  const FeaturePendingPage({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: ColorManager.scaffoldBg,
      body: SafeArea(
        child: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  Icons.hourglass_top_rounded,
                  size: 48,
                  color: ColorManager.primary,
                ),
                const SizedBox(height: 16),
                Text(
                  StringManager.featurePending,
                  key: const ValueKey('feature_pending_message'),
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.titleMedium
                      ?.copyWith(color: ColorManager.textPrimary),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
