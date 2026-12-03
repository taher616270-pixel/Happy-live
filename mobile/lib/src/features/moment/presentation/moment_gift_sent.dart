import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/presentation/moment_gift_transport.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_gift_bloc/moment_gift_bloc.dart';

/// A gift to the moment on screen was confirmed: refresh the moment's gift list,
/// close the gift sheet and tell the sender what the server said.
/// [giftBloc] and [toast] are seams for tests; the app passes neither.
void onMomentGiftSent(
  BuildContext context, {
  required int momentId,
  required String message,
  MomentGiftBloc? giftBloc,
  void Function(BuildContext context, String message)? toast,
}) {
  (giftBloc ?? di<MomentGiftBloc>()).add(GetMomentGifts(userId: momentId));
  Navigator.pop(context);
  (toast ?? (c, m) => AppToast.success(c, m))(context, message);
}

Route<dynamic>? _giftSheetFrom;

/// Every mounted `gift.host` hears the one send bloc, so a send must close the sheet exactly once: only the host on the screen that opened the sheet
/// (the one whose route is right under it) acts, and takes the claim so a second look finds nothing.
/// The claim lasts as long as the sheet [open] opens: a sheet closed without a send (a drag down) gives it up, so a later send from anywhere else
/// (a chat, a reel) closes nothing of the moments.
Future<void> claimGiftSheet(BuildContext context, Future<void> Function() open) async {
  final route = ModalRoute.of(context);
  _giftSheetFrom = route;
  try {
    await open();
  } finally {
    if (identical(_giftSheetFrom, route)) _giftSheetFrom = null;
  }
}

bool ownsGiftSheet(BuildContext context) {
  final route = ModalRoute.of(context);
  final owns = route != null && identical(route, _giftSheetFrom);
  if (owns) _giftSheetFrom = null;
  return owns;
}

/// A list of moment cards under the gift feature's send feedback and animation layer (the `gift.host` place): a gift sent from a card closes the
/// sheet and tells the sender what the server said. Without the gifts feature, [child] as it is.
Widget hostMomentGifts({required Widget child}) => Places.entry('gift.host', 'gift') == null
    ? child
    : Builder(
        builder: (context) => PlaceView('gift.host', id: 'gift', args: {
          'child': child,
          'onSent': (String message) {
            if (!ownsGiftSheet(context)) return;
            Navigator.pop(context);
            AppToast.success(context, message);
          },
        }),
      );

/// The gift sheet for a moment of a card or of the full screen picture. An accepted send adds its number to the count of the moment in [bloc]
/// (the server keeps the same number); [current] reads the moment as it is when the send is accepted.
void openGiftsOfMoment(BuildContext context, MomentBloc bloc, MomentEntity Function() current) {
  final m = current();
  claimGiftSheet(
    context,
    () => openMomentGiftSheet(
      context,
      momentId: m.momentId,
      ownerId: m.userId,
      ownerName: m.userName,
      ownerImage: m.userImage,
      onSent: (number) => bloc.add(UpdateGiftsCountEvent(momentId: m.momentId, giftsCount: current().giftsCount + number)),
    ),
  );
}
