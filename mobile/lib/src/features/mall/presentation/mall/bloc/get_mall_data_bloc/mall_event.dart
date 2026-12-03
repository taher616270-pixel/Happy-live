part of 'mall_bloc.dart';

abstract class MallEvent extends Equatable {
  final int index;
  final bool? isLoading;

  final MallEntity? selectedItem;

  const MallEvent({this.index = 0, this.isLoading = false, this.selectedItem});

  @override
  List<Object?> get props => [index, selectedItem];
}

class SelectMallItemEvent extends MallEvent {
  const SelectMallItemEvent({required MallEntity selectedItem})
      : super(selectedItem: selectedItem);
}

/// Loads one tab of the mall: GET mall/wares?type=[wareType].
class GetMallTabEvent extends MallEvent {
  final int wareType;

  /// Completed when the tab has been loaded (or failed): a pull-to-refresh waits on it.
  final Completer<void>? done;

  const GetMallTabEvent({required this.wareType, super.isLoading, this.done});

  @override
  List<Object?> get props => [...super.props, wareType];
}

class GetCarMallEvent extends GetMallTabEvent {
  const GetCarMallEvent({super.isLoading}) : super(wareType: 6);
}

class GetFramesMallEvent extends GetMallTabEvent {
  const GetFramesMallEvent({super.isLoading}) : super(wareType: 4);
}

class GetBubbleMallEvent extends GetMallTabEvent {
  const GetBubbleMallEvent({super.isLoading}) : super(wareType: 5);
}

class GetProfileFramesMallEvent extends GetMallTabEvent {
  const GetProfileFramesMallEvent({super.isLoading}) : super(wareType: 28);
}

/// A sub-tab of a kind's tab was picked (a category).
class SelectKindPickEvent extends MallEvent {
  final int wareType;
  final int pick;

  const SelectKindPickEvent({required this.wareType, required this.pick});

  @override
  List<Object?> get props => [...super.props, wareType, pick];
}

class ChangeAppBarUIMallEvent extends MallEvent {
  const ChangeAppBarUIMallEvent({required super.index});
}
