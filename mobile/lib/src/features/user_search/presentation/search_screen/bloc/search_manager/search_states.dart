import '../../../../../../core/index.dart';
import '../../../../data/model/search_model.dart';

class SearchStates extends Equatable {
  final SearchModel? data;
  final String errorMsg;
  final RequestState reqState;

  final TextEditingController searchController;
  String? selectedUserId;

  SearchStates({
    this.data,
    this.selectedUserId,
    required this.searchController,
    this.errorMsg = '',
    this.reqState = RequestState.idle,
  });

  SearchStates copyWith({
    SearchModel? data,
    String? searchController,
    String? selectedUserId,
    String? errorMsg,
    RequestState? reqState,
  }) {
    return SearchStates(
      data: data ?? this.data,
      selectedUserId: selectedUserId ?? this.selectedUserId,
      searchController: this.searchController.copyWith(text: searchController),
      errorMsg: errorMsg ?? this.errorMsg,
      reqState: reqState ?? this.reqState,
    );
  }

  @override
  List<Object?> get props => [
        data,
        errorMsg,
        reqState,
        searchController,
      ];
}
