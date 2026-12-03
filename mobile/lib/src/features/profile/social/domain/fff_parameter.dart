import 'package:equatable/equatable.dart';

/// What a follow list asks for: which list (`type`: 1 following, 2 followers, 3 friends), the page, and the search word.
/// [refresh] says the app asks by itself (a push, the pull down of the menu page) and nobody opened the list: the server then keeps the
/// red dot of that list, which only a person opening it clears.
class FFFParameter extends Equatable {
  final int? page;
  final String type;
  final String? keyWord;
  final bool? isSearch;
  final bool refresh;

  const FFFParameter({
    this.page,
    this.isSearch,
    this.keyWord,
    this.refresh = false,
    required this.type,
  });

  @override
  List<Object?> get props => [page, type, refresh];
}
