import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/component/profile/widgets/row_item_widget.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import '../bloc/extra_data_profile_bloc.dart';

/// The place whose entries add a row at the end of a user's card in a room (see [Places]).
const String roomProfileRowPlace = 'room.profile_row';

/// What the small profile sheet draws under the identity block: the rows other features add to the card (the family the user belongs to...).
/// The couple's card, the medals and the gifts are not rows any more: the identity block (`RoomProfileIdentity`) draws them.
class SecondCardRoomProfileBody extends StatelessWidget {
  const SecondCardRoomProfileBody({super.key, required this.userData});

  final UserInRoomModel userData;
  @override
  Widget build(BuildContext context) {
    return BlocBuilder<FetchExtraDataBloc, FetchExtraDataStates>(
      bloc: di.isRegistered<FetchExtraDataBloc>() ? di<FetchExtraDataBloc>() : null,
      buildWhen: (prev, curr) => prev.extraProfileData != curr.extraProfileData,
      builder: (context, state) {
        return Column(
          children: roomProfileRowWidgets(
            context,
            userData.id.toString(),
            state.extraProfileData?.raw ?? const {},
          ),
        );
      },
    );
  }
}

/// The rows at the end of the card: what features put in the `room.profile_row` place, in `order` (ties by id).
@visibleForTesting
List<Widget> roomProfileRowWidgets(
  BuildContext context,
  String userId,
  Map<String, dynamic> data,
) {
  final rows = <({int order, String id, Widget Function() build})>[
    for (final e in Places.entries(roomProfileRowPlace))
      (order: e.order, id: e.id, build: () => _placeRow(context, e, userId, data)),
  ]..sort((a, b) {
      final byOrder = a.order.compareTo(b.order);
      return byOrder != 0 ? byOrder : a.id.compareTo(b.id);
    });
  return [for (final r in rows) r.build()];
}

Widget _placeRow(BuildContext context, PlaceEntry e, String userId, Map<String, dynamic> data) {
  final builder = e.get<PlaceWidgetBuilder>('builder');
  if (builder != null) return builder(context, {'userId': userId, 'data': data});
  final title = e.get<String>('title');
  final value = e.get<String>('value');
  if (title == null || value == null || value.isEmpty) return const SizedBox.shrink();
  final icon = e.get<String>('icon');
  return RowItemWidget(
    title: title,
    widget: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (icon != null && icon.isNotEmpty) ...[Image.asset(icon, width: 20.w, height: 20.w), AppSpace.sm.wBox],
        Text(value),
      ],
    ),
  );
}
