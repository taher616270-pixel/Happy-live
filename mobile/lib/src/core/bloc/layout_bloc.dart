import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';

part 'layout_event.dart';
part 'layout_state.dart';

/// The bottom-nav tab on screen, whichever shell runs. The shell is the one
/// that switches tabs (it runs the tabs' enter/leave hooks); anyone else asks
/// for a tab with [SelectNavTabEvent] and the shell follows.
class LayoutBloc extends Bloc<LayoutEvent, LayoutState> {
  LayoutBloc() : super(const LayoutState()) {
    on<ChangeIndexEvent>(_changeIndexEvent);
    on<SelectNavTabEvent>(_selectNavTab);
  }

  /// By position in the bar ([visibleNavTabs]); 0 is the home tab.
  void _changeIndexEvent(
    ChangeIndexEvent event,
    Emitter<LayoutState> emit,
  ) {
    final tabs = visibleNavTabs();
    final i = event.currentIdex;
    emit(LayoutState(
      currentIndex: i,
      tabId: i >= 0 && i < tabs.length ? tabs[i].id : null,
    ));
  }

  void _selectNavTab(SelectNavTabEvent event, Emitter<LayoutState> emit) {
    emit(LayoutState(
      currentIndex: event.index ?? navTabIndexOf(event.tabId),
      tabId: event.tabId,
    ));
  }
}
