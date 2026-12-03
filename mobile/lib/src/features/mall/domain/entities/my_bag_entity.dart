import 'package:general/src/core/index.dart';

class MyBagEntity extends Equatable {
  final int? id;
  final String? name;
  final String? type;
  final String? image;
  final String? expire;
  final int? targetId;
  final bool isUsed;
  final bool use;
  final int? isDress;
  final int? using;
  final String? svg;
  final String? imageType;

  /// The length of the duration that starts at the first use (`expire` is empty until then).
  final int? days;

  /// The server's own answer to "does send_pack accept this pack" (`sendable` in my_pack); null from a server that does not send it yet.
  final bool? sendable;

  const MyBagEntity({
     this.name,
     this.isDress,
     required this.isUsed,
     this.expire,
     this.id,
     this.image,
     this.type,
     this.targetId,
     this.svg,
     this.using,
     this.imageType,
     this.days,
     this.sendable,
    required this.use,
  });

  /// What POST send_pack accepts. The server says so in `sendable`; an older server does not, and then the same rule is read from the
  /// fields: unused (is_used 0, using 0) and unstarted - `expire` is the day count until the clock starts and a date after it (a
  /// worn-then-taken-off pack keeps its date and is refused), so a non-digit `expire` means started. The worn state is always read
  /// live: a wear / take-off here changes the entity before the list is fetched again.
  bool get canBeSent =>
      !isUsed && (using ?? 0) == 0 && (sendable ?? RegExp(r'^\d*$').hasMatch(expire ?? ''));

  MyBagEntity copyWith({
    bool? use,
    int? using,
    bool? isUsed,
  }) {
    return MyBagEntity(
        image: image,
        name: name,
        id: id,
        type: type,
        expire: expire,
        use: use ?? this.use,
        isUsed: isUsed ?? this.isUsed,
        isDress: isDress,
        targetId: targetId,
        using: using ?? this.using,
        imageType: imageType,
        days: days,
        sendable: sendable,
        svg: svg);
  }

  @override
  List<Object?> get props => [
        id,
        type,
        image,
        name,
        expire,
        isUsed,
        isDress,
        targetId,
        svg,
        use,
        using,
    imageType,
        days,
        sendable,
      ];
}
