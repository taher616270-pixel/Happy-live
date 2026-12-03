import 'package:general/src/core/base/cache_stamp.dart';
import 'package:general/src/features/auth/domain/entities/colors_entity.dart';
import 'package:general/src/features/auth/domain/use_cases/fetch_colors_uc.dart';
import 'package:general/src/core/index.dart';

part 'colors_event.dart';
part 'colors_state.dart';

class ColorsBloc extends Bloc<ColorsEvent, ColorsState> {
  final FetchColorsUc _fetchColorsUc;

  ColorsBloc(this._fetchColorsUc) : super(const ColorsState()) {
    on<FetchColorsEvent>(_fetchColorsEvent);
  }

  Future<void> _fetchColorsEvent(
    FetchColorsEvent event,
    Emitter<ColorsState> emit,
  ) async {
    emit(state.copyWith(reqState: RequestState.loading));
    final result = await _fetchColorsUc(forceRefresh: event.forceRefresh);

    await result.fold(
      (left) async {
        emit(
          state.copyWith(
            reqState: RequestState.error,
            message: NetworkExceptions.getErrorMessage(left),
          ),
        );
      },
      (right) async {
        emit(
          state.copyWith(
            reqState: RequestState.loaded,
            message: right.message,
            colors: right.data,
          ),
        );
        await handleColors();
      },
    );
  }

  /// Awaitable fetch+apply used by the cold-start config flow so the FIRST
  /// launch after a panel color change applies the new colors into
  /// [ColorManager] BEFORE the splash navigates — otherwise the fresh tree
  /// builds against the old cached colors and only picks up the new ones on a
  /// later launch (the multi enter/exit bug). Returns once colors are applied.
  ///
  /// Returns true when the panel replied (whatever the reply held: a reply with no usable colors is applied as nothing, and the
  /// caller sees it in [PanelColors.isLoaded]), false when it could not be reached or refused. `AppBoot` tells the two apart: a
  /// reply that carries no colors is a fault to report, an unreachable panel is not.
  ///
  /// [forceRefresh] bypasses the dio HTTP cache so the GET hits the server and
  /// overwrites the stale cached entry. The config flow passes `true` only when
  /// app-check signalled a panel color change (isColorUpdated); when unchanged
  /// the colors are served from cache and this fetch is never called.
  Future<bool> fetchAndApplyColors({bool forceRefresh = false}) async {
    final result = await _fetchColorsUc(forceRefresh: forceRefresh);
    return result.fold<Future<bool>>(
      (left) async {
        // Surface the fetch failure instead of swallowing it. The cached colors
        // (already applied at the top of the config flow) remain the visible
        // fallback, but the error is logged + emitted so it is never hidden
        // (no silent fallback masking problems).
        final message = NetworkExceptions.getErrorMessage(left);
        Methods.printLog(
          '❌ fetchAndApplyColors failed: $message — keeping cached colors',
          name: 'ColorsBloc',
        );
        emit(
          state.copyWith(
            reqState: RequestState.error,
            message: message,
          ),
        );
        return false;
      },
      (right) async {
        emit(
          state.copyWith(
            reqState: RequestState.loaded,
            message: right.message,
            colors: right.data,
          ),
        );
        await handleColors();
        return true;
      },
    );
  }

  Future<void> handleColors() async {
    if (state.colors == null) {
      return;
    }

    final background = state.colors?.background?.value;
    final backgroundType = state.colors?.background?.type;

    if ((background ?? "").isNotEmpty) {
      await HiveManager().saveData(
        KeysManager.USER_BOX,
        KeysManager.BACKGROUND_KEY,
        background,
      );
      await HiveManager().saveData(
        KeysManager.USER_BOX,
        KeysManager.BACKGROUND_TYPE_KEY,
        backgroundType,
      );
    }

    // The panel's colour roles, light and dark. A role that is missing or wrong keeps the value in force, and the
    // answer is kept on the phone: a cold start paints it, and so does the next one after the panel changes.
    await PanelColors.apply(state.colors?.palette);

    // Bottom-nav icons from the panel: one {active, inactive} URL pair per
    // slot. The first five are the tabs; later ones are appended so the
    // existing indices never move. The list is taken at whatever length
    // arrives, so an older backend sending 5 keeps working. Apply
    // them to ColorManager (consumed by both nav bars) and cache the raw URL
    // list so a cold start renders the custom icons before this fetch returns.
    final navIcons = state.colors?.navIcons ?? const [];
    ColorManager.navIcons = navIcons
        .map((e) => NavIconUrls(active: e.active, inactive: e.inactive))
        .toList(growable: false);
    await HiveManager().saveData(
      KeysManager.USER_BOX,
      KeysManager.NAV_ICON_URLS_KEY,
      navIcons.map((e) => '${e.active}|${e.inactive}').toList(growable: false),
    );

    await BaseStamps.colors.save();
    // The body background rides this same colors/v2 payload (saved
    // above), so its ground_time is stamped here too — the server compares it
    // against ground_updated_at to drive cache_update.background.
    await BaseStamps.ground.save();

    // Signal any already-mounted widgets that read ColorManager statics to
    // rebuild with the freshly fetched colors (e.g. a mid-session refetch
    // triggered from the layout). On cold start the tree is built AFTER this
    // completes, so the new values are already in place.
    ConstantsManager.colorsNotifier.value++;
  }

  void applyCachedColors() {
    PanelColors.restoreCached();
    ColorManager.restoreCachedNavIcons();
  }
}
