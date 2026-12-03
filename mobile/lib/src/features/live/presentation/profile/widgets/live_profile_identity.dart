import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/core/ui/app_tokens.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/core/widgets/identity/identity_blocks.dart';
import 'package:general/src/core/widgets/identity/identity_row.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';
import 'package:general/src/features/live/presentation/profile/bloc/extra_data_profile_bloc.dart';

/// Who the live profile sheet draws the identity block for: every value comes from the live user answer and the one extra-profile
/// answer the sheet already loads, so the block asks for nothing more. The ID is the shown one (the special ID when worn), never the account `uid`.
IdentitySubject liveProfileSubject(UserInRoomModel user, {List<String> medals = const [], Map<String, dynamic>? cp}) {
  return IdentitySubject(
    userId: '${user.id ?? ''}',
    publicId: user.shownId,
    extras: UserExtras({
      ...user.identityExtras.values,
      if (medals.isNotEmpty) 'achievement_images': medals,
      if (cp != null) 'cp': cp,
    }),
    flagIso: user.countryIso,
    flagImage: user.countryImage,
    flagHidden: user.isCountryHidden == true,
    age: user.age,
    gender: user.gender,
  );
}

/// The one identity block of the live profile sheet: the identity row (ID, flag, age and gender, level), the items strip under it and the
/// cards (the couple's card), each filled by the feature that owns it. Nothing a feature does not give is drawn, and no heading.
class LiveProfileIdentity extends StatelessWidget {
  const LiveProfileIdentity({super.key, required this.user, required this.bloc, this.onOpenProfile});

  final UserInRoomModel user;
  final FetchExtraDataBloc bloc;

  /// Tapping the strip: the user's profile.
  final VoidCallback? onOpenProfile;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<FetchExtraDataBloc, FetchExtraDataStates>(
      bloc: bloc,
      buildWhen: (prev, curr) => prev.extraProfileData != curr.extraProfileData,
      builder: (context, state) => LiveProfileIdentityView(
        user: user,
        medals: state.extraProfileData?.achievementImages ?? const <String>[],
        cp: state.extraProfileData?.cp,
        onOpenProfile: onOpenProfile,
      ),
    );
  }

  /// Closes the sheet and opens the user's profile.
  static VoidCallback openProfile(BuildContext context, UserInRoomModel user) => () {
        final id = user.id;
        if (id == null || id == 0) return;
        Navigator.of(context).pop();
        Methods().userProfileNavigator(context: context, user_: const UserEntity(), extras: const {'from_room': true}, userId: id.toString());
      };
}

/// The identity block drawn from plain values (the live user and what the extra-profile answer carried).
class LiveProfileIdentityView extends StatelessWidget {
  const LiveProfileIdentityView({super.key, required this.user, this.medals = const [], this.cp, this.onOpenProfile});

  final UserInRoomModel user;
  final List<String> medals;
  final Map<String, dynamic>? cp;
  final VoidCallback? onOpenProfile;

  static const IdentityCardSize cardSize = IdentityCardSize(height: 104, title: false);

  @override
  Widget build(BuildContext context) {
    final subject = liveProfileSubject(user, medals: medals, cp: cp);
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        IdentityRow(subject: subject, copyable: true),
        if (medals.isNotEmpty) SizedBox(height: AppSpace.sm.h),
        IdentityStrip(subject: subject, centered: true, onTap: onOpenProfile),
        IdentityCard(subject: subject, size: cardSize),
      ],
    );
  }
}
