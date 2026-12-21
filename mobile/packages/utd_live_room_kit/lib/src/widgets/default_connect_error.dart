import 'package:flutter/material.dart';

import '../api/token_api.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';

/// Default view shown when the room fails to connect and the consumer did not
/// supply `onConnectError`. Replaces the otherwise-infinite loader with a clear
/// message and Retry / Exit actions.
class UTDConnectErrorView extends StatelessWidget {
  final UTDRoomTheme theme;
  final UTDRoomStrings strings;
  final VoidCallback onRetry;
  final VoidCallback onExit;

  /// The error that caused the connect to fail, when known.
  ///
  /// Two of them are the engine's FINAL answer and are shown without a Retry
  /// button, because retrying cannot change them:
  ///
  /// - [UTDServiceNotAvailableException] — the project never activated this
  ///   product type.
  /// - [UTDProjectSuspendedException] — the customer's project or account is
  ///   suspended. Its own message is addressed to the DEVELOPER (paying
  ///   restores service), so the user sees [UTDRoomStrings.serviceSuspended]
  ///   instead: an account problem must not read like a personal block.
  final Object? error;

  const UTDConnectErrorView({
    super.key,
    required this.theme,
    required this.strings,
    required this.onRetry,
    required this.onExit,
    this.error,
  });

  @override
  Widget build(BuildContext context) {
    final suspended = error is UTDProjectSuspendedException;
    final notActivated = error is UTDServiceNotAvailableException;
    final message = suspended
        ? strings.serviceSuspended
        : notActivated
            ? strings.serviceNotAvailable
            : strings.connectionFailed;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(notActivated ? Icons.block : Icons.wifi_off,
                color: theme.danger, size: 48),
            const SizedBox(height: 16),
            Text(
              message,
              textAlign: TextAlign.center,
              style: TextStyle(
                  color: theme.onSurface,
                  fontSize: 16,
                  fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 24),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                OutlinedButton(
                  onPressed: onExit,
                  style: OutlinedButton.styleFrom(
                    foregroundColor: theme.onSurface,
                    side: BorderSide(
                        color: theme.onSurface.withValues(alpha: 0.4)),
                  ),
                  child: Text(strings.exit),
                ),
                // Retrying a refusal the engine called final can't succeed, so
                // offer only Exit.
                if (!notActivated) ...[
                  const SizedBox(width: 12),
                  ElevatedButton(
                    onPressed: onRetry,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: theme.primary,
                      foregroundColor: Colors.white,
                    ),
                    child: Text(strings.retry),
                  ),
                ],
              ],
            ),
          ],
        ),
      ),
    );
  }
}
