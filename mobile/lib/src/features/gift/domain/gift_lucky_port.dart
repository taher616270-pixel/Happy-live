import 'package:flutter/widgets.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';

/// What the lucky gifts add-on (`features/lucky_gift`) gives the gift sheet.
///
/// The sheet never names a lucky class: it asks this port. With the add-on
/// installed the port is provided at start-up; without it the port is absent
/// and the sheet shows no lucky category, sends no lucky gift and draws no
/// lucky candy.
abstract interface class GiftLuckyPort {
  /// Wraps the sheet's bottom bar: the add-on reports the server's refusal of a
  /// lucky send (a toast over the sheet).
  Widget wrapSendErrors(Widget child);

  /// The button strip the sheet shows while a lucky combo runs.
  Widget candy({
    required GiftTransport transport,
    required bool showData,
    required List<Color> gradientColors,
  });

  /// The send button of the lucky path was pressed. The sheet already priced
  /// one round and checked the selection; the add-on starts the combo.
  void startCombo(GiftTransport transport);

  /// The sheet closes (or the user leaves it) while a lucky combo runs.
  void endCombo();
}

/// The lucky gifts add-on's seat in the gift sheet. Provided once by the
/// add-on's module; [reset] is a test seam.
class GiftLucky {
  GiftLucky._();

  static GiftLuckyPort? _port;

  static void provide(GiftLuckyPort port) => _port = port;

  /// Null when the add-on is not installed.
  static GiftLuckyPort? get port => _port;

  static bool get installed => _port != null;

  /// Whether the sheet over [transport] offers lucky gifts at all: the add-on
  /// is there AND the destination seats someone (a place; not a
  /// moment or a reel).
  static bool offeredOn(GiftTransport transport) =>
      installed && transport.supportsLuckyGifts;

  static Widget wrapSendErrors(Widget child) =>
      _port?.wrapSendErrors(child) ?? child;

  static void reset() => _port = null;
}
