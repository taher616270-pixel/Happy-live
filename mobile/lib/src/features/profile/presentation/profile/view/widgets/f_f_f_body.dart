import 'package:general/src/features/profile/social/presentation/social_service.dart';
import 'package:general/src/features/profile/presentation/profile/view/widgets/unread_count_of.dart';
import 'package:general/src/features/profile/profile_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/profile/presentation/profile/view/components/fff_info_body.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class FFLFBody extends StatelessWidget {
  const FFLFBody({
    super.key,
    required this.data,
    this.isMyProfile,
    this.textColor,
    this.dividerColor,
    this.countFontSize = 14,
    this.titleFontSize = 14,
    this.titleWeight = FontWeight.w600,
  });

  final UserEntity? data;
  final bool? isMyProfile;
  final Color? textColor;
  final Color? dividerColor;
  final double countFontSize;
  final double titleFontSize;
  final FontWeight titleWeight;

  /// The views of a visited user are a total the features that have views (moments, reels) add to the answer: the key is not
  /// there without them, and then there is nothing to count.
  static bool _hasViews(UserEntity? data) =>
      data?.extras.has('total_views') ?? false;

  @override
  Widget build(BuildContext context) {
    final bool myProfile = isMyProfile ?? false;

    // Another person's page: his followers, friends and visitors (and their counts) are his alone; a visitor sees the views and the people he follows.
    if (!myProfile) {
      return Row(
        mainAxisAlignment: MainAxisAlignment.spaceAround,
        children: [
          if (_hasViews(data))
            Expanded(
              child: FFLFInfoBody(
                countFontSize: countFontSize,
                titleFontSize: titleFontSize,
                titleWeight: titleWeight,
                textColor: textColor,
                isMyProfile: false,
                count: '${data?.extras.integer('total_views') ?? "0"}',
                title: StringManager.views.tr(),
                unreadKey: null,
                onTap: () {},
              ),
            ),
          Expanded(
            child: FFLFInfoBody(
              countFontSize: countFontSize,
              titleFontSize: titleFontSize,
              titleWeight: titleWeight,
              textColor: textColor,
              isMyProfile: false,
              tappable: true,
              count: '${data?.extras.integer('number_of_followings') ?? "0"}',
              title: ProfileStrings.theirFollowing.tr(),
              unreadKey: null,
              onTap: () {
                final id = data?.id;
                if (id != null) di<SocialService>().openOthersFollowing(context, '$id');
              },
            ),
          ),
        ],
      );
    }

    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceAround,
      children: [
        Expanded(
          child: FFLFInfoBody(
            countFontSize: countFontSize,
            titleFontSize: titleFontSize,
            titleWeight: titleWeight,
            textColor: textColor,
            isMyProfile: myProfile,
            count: '${data?.extras.integer('number_of_followings') ?? "0"}',
            title: ProfileStrings.myFollowing.tr(),
            unreadKey: null,
            onTap: () {
              di<SocialService>().openRelations(context, SocialTab.following);
            },
          ),
        ),
        Expanded(
          child: FFLFInfoBody(
            countFontSize: countFontSize,
            titleFontSize: titleFontSize,
            titleWeight: titleWeight,
            textColor: textColor,
            isMyProfile: myProfile,
            count: '${data?.extras.integer('number_of_fans') ?? "0"}',
            title: ProfileStrings.myFollowers.tr(),
            // the server counts the new followers under `followeds` (the follows that point at me)
            unreadKey: 'followeds',
            onTap: () {
              di<SocialService>().openRelations(context, SocialTab.followers);
            },
          ),
        ),
        Expanded(
          child: FFLFInfoBody(
            countFontSize: countFontSize,
            titleFontSize: titleFontSize,
            titleWeight: titleWeight,
            textColor: textColor,
            isMyProfile: myProfile,
            count: '${data?.extras.integer('number_of_friends') ?? "0"}',
            title: ProfileStrings.friends.tr(),
            unreadKey: 'friend',
            onTap: () {
              di<SocialService>().openRelations(context, SocialTab.friends);
            },
          ),
        ),
        Expanded(
            child: FFLFInfoBody(
              countFontSize: countFontSize,
              titleFontSize: titleFontSize,
              titleWeight: titleWeight,
              textColor: textColor,
              isMyProfile: myProfile,
              count: '${data?.extras.integer('profile_visitors') ?? "0"}',
              title: ProfileStrings.visitors.tr(),
              unreadKey: 'visitor',
              onTap: () {
                di<SocialService>().openRelations(context, SocialTab.visitors);
                if (myProfile &&
                    unreadCountOf(
                          di<FetchUserDataBloc>().state.userEntity,
                          'visitor',
                        ) !=
                        0) {
                  di<SocialService>().preloadVisitors();
                }
              },
            ),
          ),
      ],
    );
  }
}
