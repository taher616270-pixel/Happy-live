import 'package:general/src/core/index.dart';

class SearchParameter extends Equatable {
  final String keyWord;
  final String? scope;
  final String? page;

  const SearchParameter({
    required this.keyWord,
    this.scope,
    this.page,
  });

  @override
  List<Object?> get props => [keyWord, scope, page];
}
