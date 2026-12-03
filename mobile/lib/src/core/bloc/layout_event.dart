part of 'layout_bloc.dart';

sealed class LayoutEvent extends Equatable {
  const LayoutEvent();
}

final class ChangeIndexEvent extends LayoutEvent {
  final int currentIdex;

  const ChangeIndexEvent({this.currentIdex = 0});

  @override
  List<Object?> get props => [currentIdex];
}

/// Show the tab with [tabId]. [index] is its place in the bar the shell drew,
/// when the shell knows it (a themed shell may leave tabs out).
final class SelectNavTabEvent extends LayoutEvent {
  final String tabId;
  final int? index;

  const SelectNavTabEvent(this.tabId, {this.index});

  @override
  List<Object?> get props => [tabId, index];
}
