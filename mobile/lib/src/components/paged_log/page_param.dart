import 'package:general/src/core/index.dart';

/// Pagination-only parameter for the logs that list by page.
class PageParam extends Equatable {
  final int page;

  const PageParam({this.page = 1});

  @override
  List<Object?> get props => [page];
}
