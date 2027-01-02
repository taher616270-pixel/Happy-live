import 'package:general/src/features/family/family_standing.dart';
import 'package:equatable/equatable.dart';
import 'package:general/src/core/constants/enums.dart';
import 'package:general/src/features/family/domain/entities/show_family_entity.dart';


class FamilyRankEntity extends Equatable {
  final int? id;
  final String? name;
  final String? introduce;
  final String? img;
  /// Position on the board plus, for the reader's own family only, the total and the gap.
  ///
  /// `rank` is the position and never a figure: the family's total is money, and the server ships it as `score` to
  /// that family's own members only.
  final FamilyStanding standing;
  final FamilyLevelEntity? familyLevelEntity;
  final RequestState joinFamilyRequestState;

  const FamilyRankEntity({
    this.id,
    this.name,
    this.introduce,
    this.img,
    this.standing = const FamilyStanding(),
    this.familyLevelEntity,
    this.joinFamilyRequestState = RequestState.idle,
  });

  FamilyRankEntity copyWith({
    RequestState? joinFamilyRequestState,
  }) {
    return FamilyRankEntity(
        id: id,
        name: name,
        joinFamilyRequestState:
            joinFamilyRequestState ?? this.joinFamilyRequestState,
        standing: standing,
        img: img,
        introduce: introduce,
        familyLevelEntity: familyLevelEntity);
  }

  @override
  List<Object?> get props => [
        id,
        name,
        introduce,
        img,
        standing,
        familyLevelEntity,
        joinFamilyRequestState,
      ];
}
