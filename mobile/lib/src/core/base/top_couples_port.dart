import 'package:equatable/equatable.dart';
import 'package:general/src/core/index.dart';

/// One person of a couple on a couples board.
class TopCouplePerson extends Equatable {
  const TopCouplePerson({required this.id, required this.name, required this.avatar});

  final int id;
  final String name;

  /// The picture's address; empty when the person has none.
  final String avatar;

  @override
  List<Object?> get props => [id, name, avatar];
}

/// One couple of a couples board, as a screen that only shows the board needs it: the two people. The feature that owns the board may
/// extend it with what only it uses (the place, the number the board ranks by).
class TopCouple extends Equatable {
  const TopCouple({required this.userOne, required this.userTwo});

  final TopCouplePerson userOne;
  final TopCouplePerson userTwo;

  @override
  List<Object?> get props => [userOne, userTwo];
}

/// THE PORT of a couples board for a screen that only shows it (a home with three boards side by side): the first three couples of the
/// current round, in place order, fewer when there are fewer, empty when there is no round. The feature that owns the board registers it
/// (`di.registerLazySingleton<TopCouplesPort>`); a screen asks `di.isRegistered<TopCouplesPort>()` first, which is false when that feature
/// is not installed, and never touches anything else of it.
abstract class TopCouplesPort {
  ResultFuture<List<TopCouple>> fetch();
}
