import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/feature_module.dart';

/// Hooks a feature can ask the app to call at the points `core` must not
/// know feature internals for. Every method defaults to a no-op through
/// [FeatureLifecycleDefaults], so a feature overrides only what it needs.
abstract class FeatureLifecycle {
  /// After this module's dependencies were registered: on cold start, and
  /// again after every container rebuild (sign-out, account switch), because
  /// that rebuild registers them from scratch.
  Future<void> onAppStart();

  /// After a successful sign-in / account switch, with the account that is
  /// now current.
  Future<void> onSessionStarted(String accountId);

  /// On sign-out and before an account switch: drop per-user state (lazy
  /// singletons holding a user, SDK sessions).
  Future<void> onSessionEnd();
}

mixin FeatureLifecycleDefaults implements FeatureLifecycle {
  @override
  Future<void> onAppStart() async {}

  @override
  Future<void> onSessionStarted(String accountId) async {}

  @override
  Future<void> onSessionEnd() async {}
}

/// Runs a lifecycle hook on every module that opted in. One module failing
/// never stops the others: sign-out must finish cleaning even when a feature
/// throws.
class FeatureLifecycleRunner {
  const FeatureLifecycleRunner._();

  /// A hook that never completes must not hang sign-out or the first frame:
  /// each call gets this long, then it is logged and skipped.
  static Duration hookTimeout = const Duration(seconds: 5);

  static Future<void> appStart(Iterable<FeatureModule> modules) =>
      _each(modules, (m) => m.onAppStart());

  static Future<void> sessionStarted(
          Iterable<FeatureModule> modules, String accountId) =>
      _each(modules, (m) => m.onSessionStarted(accountId));

  static Future<void> sessionEnd(Iterable<FeatureModule> modules) =>
      _each(modules, (m) => m.onSessionEnd());

  /// An identity change, in the only safe order: the old account's features
  /// clean up while the old container is intact ([sessionEnd]), the container
  /// is rebuilt ([rebuild]), then — only if there is a new current account —
  /// the features hear about it ([sessionStarted]). Passing [newAccountId]
  /// null is a plain sign-out. Adding a linked account that is not the current
  /// one must NOT go through here at all.
  static Future<void> transition({
    required Iterable<FeatureModule> modules,
    required Future<void> Function() rebuild,
    String? newAccountId,
  }) async {
    await sessionEnd(modules);
    await rebuild();
    if (newAccountId != null) await sessionStarted(modules, newAccountId);
  }

  static Future<void> _each(Iterable<FeatureModule> modules,
      Future<void> Function(FeatureLifecycle) call) async {
    // In parallel, not one after another: a hook that hangs on the web
    // (a plugin with no web side) used to add its whole timeout to every
    // sign-in, session end and container rebuild, stacked per module, and
    // the person sat on the login screen long after the server had let
    // them in. The phases themselves stay ordered (end, rebuild, start);
    // only the modules within one phase run together, each still isolated
    // by its own timeout and failure.
    await Future.wait([
      for (final Object module in modules)
        if (module is FeatureLifecycle)
          () async {
            try {
              await call(module).timeout(hookTimeout);
            } catch (error, stack) {
              // A feature's hook failing must not block the rest, but it
              // must not be silent either: say which module and why.
              debugPrint(
                  'FeatureLifecycle: ${module.runtimeType} failed: $error');
              debugPrintStack(stackTrace: stack, maxFrames: 5);
            }
          }(),
    ]);
  }
}
