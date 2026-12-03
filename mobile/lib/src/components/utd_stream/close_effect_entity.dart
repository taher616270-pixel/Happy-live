import 'package:general/src/core/index.dart';

class CloseEffectEntity extends Equatable {
  bool? showGift;
  bool? showEntring;
  bool? showAnnouncement;

  CloseEffectEntity({
    this.showGift,
    this.showEntring,
    this.showAnnouncement,
  });

  CloseEffectEntity copyWith({
    bool? showGift,
    bool? showEntring,
    bool? showAnnouncement,
  }) {
    return CloseEffectEntity(
      showGift: showGift ?? this.showGift,
      showEntring: showEntring ?? this.showEntring,
      showAnnouncement: showAnnouncement ?? this.showAnnouncement,
    );
  }

  @override
  List<Object?> get props => [showGift, showEntring, showAnnouncement];
}
