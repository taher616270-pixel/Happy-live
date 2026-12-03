import 'package:general/src/features/profile/profile_strings.dart';
import 'package:general/src/features/profile/social/presentation/social_service.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// How a block call ended: [message] is what the server said (shown to the user).
class ProfileBlockResult {
  const ProfileBlockResult.done(this.message) : error = null;

  const ProfileBlockResult.failed(String this.error) : message = '';

  final String message;
  final String? error;
}

/// What the user sees when they block someone: the loading toast, the answer, then the
/// screen closes (unless [leaveScreen] is false). The call itself is the caller's; this only draws it.
/// [confirmAndRun] asks first ("Block this person?") and is what the `user.block` place offers other features.
abstract final class ProfileBlockFlow {
  const ProfileBlockFlow._();

  static Future<bool> run(
    BuildContext context,
    String userId,
    Future<ProfileBlockResult> Function(String userId) block, {
    bool leaveScreen = true,
  }) async {
    AppToast.show(context, '', tone: AppToastTone.success, loading: true);
    final result = await block(userId);
    if (!context.mounted) return false;
    final error = result.error;
    if (error != null) {
      AppToast.error(context, error);
      return false;
    }
    AppToast.success(context, result.message);
    di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
    di<SocialService>().personBlocked(userId);
    if (leaveScreen) Navigator.pop(context);
    return true;
  }

  /// Asks once, then blocks through the social service; true when the person is blocked now.
  static Future<bool> confirmAndRun(BuildContext context, String userId, {bool leaveScreen = true}) async {
    final yes = await AppConfirmDialog.show(
      context,
      title: ProfileStrings.addToBlacklist.tr(),
      body: ProfileStrings.sureBlock.tr(),
      confirmLabel: ProfileStrings.addToBlacklist.tr(),
      danger: true,
    );
    if (!yes || !context.mounted) return false;
    return run(context, userId, (id) async {
      final answer = await di<SocialService>().block(id);
      return answer.error == null ? ProfileBlockResult.done(answer.message) : ProfileBlockResult.failed(answer.error!);
    }, leaveScreen: leaveScreen);
  }
}
