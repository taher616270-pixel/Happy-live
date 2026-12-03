import 'package:general/src/features/profile/profile_strings.dart';
import 'package:general/src/features/profile/profile_user_fields.dart';
import 'package:percent_indicator/circular_percent_indicator.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/features/profile/domain/entities/multi_images_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/profile_routes.dart';

/// The dialog that shows how complete the account's profile is and leads to the screen that completes it.
void showProfileCompleteInfo(BuildContext? context, MyDataEntity? user) {
  if (context == null) return;
  bool isShowDialog = true;

  List<dynamic> userValues = [
    user?.name,
    user?.extras.object('country')?['name'],
    user?.profile?.gender,
    user?.profile?.image,
    user?.profile?.birthday,
    user?.bio,
    user?.multiImages,
  ];

  int countAvailable(List<dynamic> values) {
    return values.where((value) {
      if (value == null) return false;
      if (value is String && value.trim().isEmpty) return false;
      if (value is List<MultiImagesEntity> && value.isEmpty) return false;
      return true;
    }).length;
  }

  double calculatePercentage(List<dynamic> values, {int total = 7}) {
    int available = countAvailable(values);
    return (available / total) * 100;
  }

  bool shouldShowDialog = calculatePercentage(userValues) < 100;

  if (isShowDialog && shouldShowDialog) {
    if (!context.mounted) return;
    AppDialog.open(
      context: context,
      barrierDismissible: true,
      builder: (dialogContext) => AppDialog.animated(
        showIcon: false,
        title: ProfileStrings.completeYourInfoData.tr(),
        description: ProfileStrings.completeProfileInfo.tr(),
        conText: StringManager.ok.tr(),
        isHideConfirm: false,
        isUpdateDialog: true,
        onTapCancel: () {
          navKey.currentState?.pop();
          isShowDialog = false;
        },
        onTap: () {
          navKey.currentState?.pop();

          bool isBasicInfoComplete =
              user?.name?.toString().trim().isNotEmpty == true &&
                  user?.extras.object('country')?['name']
                          ?.toString()
                          .trim()
                          .isNotEmpty ==
                      true &&
                  user?.profile?.gender
                          ?.toString()
                          .trim()
                          .isNotEmpty ==
                      true &&
                  user?.profile?.image
                          ?.toString()
                          .trim()
                          .isNotEmpty ==
                      true &&
                  user?.profile?.birthday
                          ?.toString()
                          .trim()
                          .isNotEmpty ==
                      true &&
                  user?.bio?.toString().trim().isNotEmpty == true;
          if (isBasicInfoComplete) {
            navKey.currentState?.pushNamed(
              ProfileRoutes.addMultiPicture,
            );
          } else {
            navKey.currentState?.pushNamed(
              ProfileRoutes.editProfile,
              arguments: user,
            );
          }
          isShowDialog = false;
        },
        child: Padding(
          padding: context.paddingAll(20),
          child: CircularPercentIndicator(
            backgroundColor: AppRole.accentSoft,
            percent: calculatePercentage(userValues) / 100,
            radius: 70.r,
            lineWidth: 14.w,
            animateFromLastPercent: true,
            addAutomaticKeepAlive: true,
            progressColor: AppRole.actionInk,
            curve: Curves.ease,
            center: TextWidget(
              "${calculatePercentage(userValues).toInt()}%",
              style: context.bodyMedium,
            ),
          ),
        ),
      ),
    ).then((_) {
      isShowDialog = false;
    });
  }
}
