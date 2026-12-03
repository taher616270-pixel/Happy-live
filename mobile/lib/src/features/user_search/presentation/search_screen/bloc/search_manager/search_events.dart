import 'package:equatable/equatable.dart';

abstract class SearchEvents extends Equatable {
  const SearchEvents();
  @override
  List<Object?> get props => const [];
}

class SearchEvent extends SearchEvents {
  final String keyWord;
  /// The search path the server answers under, when it is not the general one (the caller names it).
  final String? scope;
  final String? page;
  final bool? loading;

  const SearchEvent({
    required this.keyWord,
    this.scope,
    this.page,
    this.loading,
  });

  @override
  List<Object?> get props => [keyWord, scope, page, loading];
}

class UserSelectedEvent extends SearchEvents {
  final String userId;

  const UserSelectedEvent(this.userId);

  @override
  List<Object?> get props => [userId];
}
