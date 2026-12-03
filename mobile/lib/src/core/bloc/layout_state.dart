part of 'layout_bloc.dart';

class LayoutState extends Equatable {
  /// Place of the current tab in the bar.
  final int currentIndex;

  /// Id of the current [NavTab]; null until a shell opened one.
  final String? tabId;

  const LayoutState({
    this.currentIndex = 0,
    this.tabId,
  });

  LayoutState copyWith({
    int? currentIndex,
    String? tabId,
  }) {
    return LayoutState(
      currentIndex: currentIndex ?? this.currentIndex,
      tabId: tabId ?? this.tabId,
    );
  }

  @override
  List<Object?> get props => [currentIndex, tabId];
}
