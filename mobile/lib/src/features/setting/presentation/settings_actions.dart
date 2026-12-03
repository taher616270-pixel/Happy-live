import 'package:general/src/core/base/cache_clearers.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/setting/presentation/cache_size_text.dart';
import 'package:general/src/features/setting/setting.dart';

/// What each row of the settings screen does when tapped, in row order.
class SettingsActions {
  const SettingsActions._();

  static void accountSettingsTap() =>
      SafeNavigator.context?.pushNamedRoute(Routes.accountSettingPage);

  static void languageTap() => SafeNavigator.context?.pushNamedRoute(
        Routes.languageScreen,
        arguments: false,
      );

  static void deleteAccountTap() =>
      SafeNavigator.context?.pushNamedRoute(Routes.deleteAccountPage);

  static void aboutUsTap() =>
      SafeNavigator.context?.pushNamedRoute(Routes.aboutUsPage);

  static void privacyTap() =>
      SafeNavigator.context?.pushNamedRoute(Routes.privacy);

  static VoidCallback clearCacheTap({required BuildContext context}) =>
    () {
      AppConfirmDialog.show(
        context,
        title: StringManager.clearCache.tr(),
        body: StringManager.clearCacheDesc.tr(),
        onConfirm: () async {
          try {
            // Wipe every cache the app and its features registered.
            await CacheClearers.clearAll();
            PaintingBinding.instance.imageCache.clear();
            PaintingBinding.instance.imageCache.clearLiveImages();
            // Also purge the persistent HTTP response cache
            // (FileCacheStore) so cached catalog/bootstrap GET bodies
            // don't survive the user-facing "Clear cache".
            await DioFactory.clearHttpCache();
            CacheSizeText.cleared.value++;

            if (context.mounted) {
              AppToast.success(context, StringManager.cacheClearedSuccessfully.tr());
            }
          } catch (e) {
            if (context.mounted) {
              AppToast.error(context, StringManager.errorClearingCache.tr());
            }
            rethrow;
          }
        },
      ).catchError((_) => false);
    };

  static VoidCallback logOutTap({required BuildContext context}) =>
    () {
      AppConfirmDialog.show(
        context,
        title: StringManager.logOut.tr(),
        body: StringManager.logOutDescribe.tr(),
        danger: true,
        onConfirm: () async {
          if (ActiveSessions.any) {
            // The session's own exit handles all its cleanup (its own cleanup).
            await ActiveSessions.leave(context);
            Future.delayed(const Duration(milliseconds: 300), () {
              di<LogOutBloc>().add(const LogOutEvent());
            });
          } else {
            di<LogOutBloc>().add(const LogOutEvent());
          }
        },
      );
    };
}
