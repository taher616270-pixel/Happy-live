import 'package:general/src/features/gift/gift_types.dart';
import 'package:flutter/foundation.dart';


/// Timings for repeated gift sending. They belong to gifts, not to places:
/// anywhere a gift box opens - place, moment, reel - these behave the
/// same way.
///
/// The two durations below look alike and are not. Naming them both "combo
/// window" once was enough to flatten a deliberate difference: the lucky
/// session was cut from three seconds to one, which did not shorten a wait,
/// it shortened how long the user was allowed to keep tapping. So they carry
/// their own names now, and the difference is written down.
///
/// Both are panel-set on the backend (`GiftComboSettings`) and shipped as
/// `gift_combo: {normal_delay_ms, lucky_session_ms}` on app-check
/// (VersionController) and on every session entry - see
/// [applyFromJson], called from `ConfigModel.fromJson` and
/// the session-entry model. A response that omits the key (old server, or
/// the very first app-check before either request has returned) leaves
/// whatever is currently in effect untouched, which on a fresh install is the
/// defaults below - so the app never changes behaviour without the panel
/// actually saying so.
class GiftCombo {
  const GiftCombo._();

  /// NORMAL GIFTS - a send delay.
  ///
  /// Nothing is sent while this runs. Each tap restarts it and adds to the
  /// count; when it expires, the whole batch goes at once. So this duration is
  /// literally how long the user waits to see their gift, and the progress
  /// ring drains over exactly it - the ring used to finish 900ms early, which
  /// read as the app hanging.
  ///
  /// Zero is a valid setting and means no combo: the gift leaves on the tap,
  /// with no ring at all (there is nothing left to drain over).
  static Duration normalSendDelay = const Duration(seconds: 1);

  /// LUCKY GIFTS - a session length, not a delay.
  ///
  /// Sending here does NOT wait for this. Taps accumulate and
  /// [luckyFlushInterval] ships them continuously, so the gift is already on
  /// its way while the user is still tapping. What this controls is how long
  /// the lucky panel stays open after the last tap - the window in which they
  /// may keep going. When it expires the session ends and the gift box comes
  /// back.
  ///
  /// Three seconds because a lucky gift is meant to be tapped repeatedly while
  /// chasing the prize; cutting it makes the panel close in the user's face.
  /// Never zero: that would close the panel on the very first tap, so
  /// [applyFromJson] refuses anything below [_luckySessionFloor].
  static Duration luckySessionTimeout = const Duration(seconds: 3);

  /// The backend's own floor for the lucky session (`GiftComboSettings::
  /// LUCKY_MIN_SECONDS`), enforced again here so a malformed response can
  /// never hand the panel-close timer a zero or negative duration.
  static const Duration _luckySessionFloor = Duration(seconds: 1);

  /// How often accumulated lucky taps are flushed to the server.
  ///
  /// NOT a user-facing setting and not configurable: each tap only increments
  /// a counter, and this is what keeps a fast tapper from firing one request
  /// per tap at the server. Lowering it to zero would do exactly that.
  static const Duration luckyFlushInterval = Duration(seconds: 1);

  /// Applies the `gift_combo` block of a VersionController or
  /// session-entry response - `giftCombo` is that key's own value
  /// (already unwrapped), so callers pass `json['gift_combo']` directly.
  ///
  /// Anything other than the expected shape (missing key, wrong type, a
  /// value below the floor the backend itself enforces) leaves the current
  /// duration untouched instead of handing a null or a zero to a Timer.
  static void applyFromJson(dynamic giftCombo) {
    if (giftCombo is! Map) return;

    final normalMs = giftCombo['normal_delay_ms'];
    if (normalMs is num && normalMs >= 0) {
      normalSendDelay = Duration(milliseconds: normalMs.toInt());
    }

    final luckyMs = giftCombo['lucky_session_ms'];
    if (luckyMs is num &&
        luckyMs >= _luckySessionFloor.inMilliseconds) {
      luckySessionTimeout = Duration(milliseconds: luckyMs.toInt());
    }
  }

  /// Which combo widget is on screen, if any. The gift sheet reads it to know
  /// whether to hide itself (lucky) or sit beside the combo (normal).
  ///
  /// It used to be a static on the place's GiftBottomBar, which is why a combo
  /// widget had to import a place file to know its own state.
  static final ValueNotifier<TypeCandy> active =
      ValueNotifier<TypeCandy>(TypeCandy.non);
}
