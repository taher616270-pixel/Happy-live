import 'package:general/src/features/profile/profile_routes.dart';
import 'package:general/src/features/profile/user_profile_parameter.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/features/profile/profile_complete_info.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/presentation/profile/view/page/edit_info_screen/bloc/edit_information/edit_information_bloc.dart';
import 'package:general/src/features/profile/presentation/profile/view/page/edit_info_screen/edit_profile_screen.dart';
import 'package:general/src/features/profile/presentation/profile/view/profile_screen.dart';
import 'package:general/src/features/profile/profile_me_looks.dart';
import 'package:general/src/features/profile/presentation/profile/view/widgets/f_f_f_body.dart';
import 'package:general/src/features/profile/edit_profile_parameter.dart';

/// What the profile puts in the places the rest of the app reads by key (the app imports nothing of it):
///  * `user.edit`           ops `sheet` (`context`, `content`, `isUsername`: the quick-edit sheet of the name
///                          or the bio), `page` (`context`: the edit-profile page) and `photo` (pick, crop and save the profile photo).
///  * `user.open`           call: opens a user's profile page (`context`; `userId` or `user` (a UserEntity), none = the
///                          viewer's own; `replace`: take the place of the page that opens it; `extras`). Answers when the page closes.
///  * `profile.stats_row`   builder: the row of counters under the name (args `user`, `isMyProfile`,
///                          `countFontSize`, `titleFontSize`, `titleWeight`, `textColor`).
///  * `profile.complete_info` call: the dialog of how complete the profile is (`context`, `user`).
/// `menu.page`: the profile's own "me" page, drawn instead of the app's plain one.
final PlaceEntry profilePageEntry = PlaceEntry(id: 'profile', feature: 'profile', data: {
  'builder': ((BuildContext context, Map<String, Object?> args) => const ProfileMeLooked(classic: ProfilePage())) as PlaceWidgetBuilder,
});

/// The edit button of the profile opens the whole profile editor.
Future<void> openProfileEditor(BuildContext context) =>
    Navigator.of(context).pushNamed(ProfileRoutes.editProfile, arguments: MyDataModel.getInstance());

final PlaceEntry profileCompleteInfoEntry = PlaceEntry(id: 'profile', feature: 'profile', data: {
  'call': (Map<String, Object?> args) async {
    showProfileCompleteInfo(args['context'] as BuildContext?, args['user'] as MyDataEntity?);
    return const <String, Object?>{'ok': true};
  },
});

final PlaceEntry userEditEntry = PlaceEntry(id: 'profile', feature: 'profile', data: {
  'call': (Map<String, Object?> args) async {
    switch (args['op']) {
      case 'sheet':
        di<EditInformationBloc>().add(AssignInformationEvent());
        showAppBottomSheet<void>(
          args['context'] as BuildContext,
          child: EditInfoScreen(
            params: EditProfileParameter(
              content: '${args['content']}',
              isUsername: args['isUsername'] == true,
            ),
          ),
        );
      case 'page':
        await Navigator.of(args['context'] as BuildContext).pushNamed(ProfileRoutes.editProfile);
      case 'photo':
        di<EditInformationBloc>().add(AssignInformationEvent());
        di<EditInformationBloc>().add(const PickImageEvent(fromCamera: false));
    }
    return const <String, Object?>{'ok': true};
  },
});

final PlaceEntry profileStatsRowEntry = PlaceEntry(id: 'profile', feature: 'profile', data: {
  'builder': ((BuildContext context, Map<String, Object?> args) => FFLFBody(
        data: args['user'] as UserEntity?,
        isMyProfile: args['isMyProfile'] as bool?,
        countFontSize: (args['countFontSize'] as double?) ?? 14,
        titleFontSize: (args['titleFontSize'] as double?) ?? 14,
        titleWeight: (args['titleWeight'] as FontWeight?) ?? FontWeight.w600,
        textColor: args['textColor'] as Color?,
      )) as PlaceWidgetBuilder,
});

final PlaceEntry userOpenEntry = PlaceEntry(id: 'profile', feature: 'profile', data: {
  'call': (Map<String, Object?> args) async {
    final context = args['context'] as BuildContext;
    final userId = args['userId'] as String?;
    final user = args['user'] as UserEntity?;
    final replace = args['replace'] == true;
    final extras = (args['extras'] as Map<String, Object?>?) ?? const <String, Object?>{};
    final me = MyDataModel.getInstance();
    UserProfileParameter param;
    if (userId == null && user == null) {
      param = UserProfileParameter(extras: extras, userData: me.convertMyDataEntityToUserEntity(me));
    } else if (userId == me.id.toString()) {
      param = UserProfileParameter(extras: extras, userData: me.convertMyDataEntityToUserEntity(me));
    } else if (userId != null) {
      param = UserProfileParameter(extras: extras, userId: userId);
    } else {
      param = UserProfileParameter(extras: extras, userData: user);
    }
    final navigator = Navigator.of(context);
    if (!replace) {
      await navigator.pushNamed(ProfileRoutes.userProfile, arguments: param);
    } else if (userId != null) {
      await navigator.pushReplacementNamed(ProfileRoutes.userProfile, arguments: param);
    } else {
      await navigator.popAndPushNamed(ProfileRoutes.userProfile, arguments: param);
    }
    return const <String, Object?>{'ok': true};
  },
});
