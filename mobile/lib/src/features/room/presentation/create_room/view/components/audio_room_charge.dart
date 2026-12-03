import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/components/spend_price/price_parse.dart';
import 'package:general/src/features/room/domain/entities/create_paid_room_entity.dart';

/// Whether an audio-room create may go out, and at what confirmed price.
typedef AudioRoomCharge = ({bool proceed, int? price});

/// The gate in front of an AUDIO room create (RoomRepoService charges
/// `paid_room_amount` when `paid_room` is on, for audio rooms only).
///
/// [loadSettings] reads `room_settings` fresh for this create - a copy loaded
/// once per session goes stale the moment the admin switches paid rooms on.
/// It returns null when the read failed. Only a successful read that says the
/// room is free skips the confirm; a failed read is "the server may charge,
/// amount unknown", so the user still confirms (price "—").
Future<AudioRoomCharge> confirmAudioRoomCharge(
  BuildContext context, {
  required Future<CreatePaidRoomEntity?> Function() loadSettings,
  String? roomName,
}) async {
  final settings = await loadSettings();
  if (settings != null && !settings.isPaidRoom) {
    return (proceed: true, price: null);
  }
  if (!context.mounted) return (proceed: false, price: null);
  final approval = await Places.call('wallet.confirm_spend', {'context': context, 'title': RoomStrings.createRoom.tr(), 'price': settings == null
        ? null
        : parsePrice(settings.paidRoomAmount), 'itemName': roomName, 'fixedPalette': true});
  return (proceed: approval?['approved'] == true, price: (approval?['price'] as int?));
}
