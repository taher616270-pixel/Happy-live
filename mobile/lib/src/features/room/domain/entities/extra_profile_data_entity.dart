import 'package:general/src/features/room/room_slots.dart';
import 'package:equatable/equatable.dart';
import 'package:general/src/components/utd_stream/received_item_model.dart';


class ExtraProfileDataEntity extends Equatable {
  /// The payload as the server sent it: the rows features add to the card
  /// ([roomProfileRows]) read their own keys from it.
  final Map<String, dynamic> raw;
  final List<String>? achievementImages;
  final List<ReceivedItemModel>? gifts;
  final Map<String, dynamic>? cp;

  /// The CP partner's face and name from the raw `cp` object, empty when none.
  String get cpPartnerImage => _cpPartner('image');
  String get cpPartnerName => _cpPartner('name');
  String _cpPartner(String key) {
    final user = cp?['user'];
    return user is Map ? '${user[key] ?? ''}' : '';
  }
  final bool? isFollow;

  const ExtraProfileDataEntity({
    this.raw = const {},
    this.achievementImages,
    this.gifts,
    this.cp,
    this.isFollow,
  });

  @override
  List<Object?> get props => [
        raw,
        achievementImages,
        gifts,
        cp,
        isFollow,
      ];
}
