import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/live/presentation/profile/bloc/extra_data_profile_bloc.dart';

/// What the live profile sheet draws under the identity block: the rows other features add to the card (the family the user belongs to...).
/// The couple's card, the medals and the gifts are not rows any more: the identity block (`LiveProfileIdentity`) draws them.
class SecondCardLiveProfileBody extends StatelessWidget {
  const SecondCardLiveProfileBody({super.key, required this.userData});

  final UserInRoomModel userData;
  @override
  Widget build(BuildContext context) {
    return BlocBuilder<FetchExtraDataBloc, FetchExtraDataStates>(
      bloc: di.isRegistered<FetchExtraDataBloc>() ? di<FetchExtraDataBloc>() : null,
      buildWhen: (prev, curr) => prev.extraProfileData != curr.extraProfileData,
      builder: (context, state) {
        return Column(
          children: [
            for (final row in liveProfileRows.visible())
              row.builder(
                context,
                LiveProfileSubject(
                  userId: userData.id.toString(),
                  data: state.extraProfileData?.raw ?? const {},
                ),
              ),
          ],
        );
      },
    );
  }
}
