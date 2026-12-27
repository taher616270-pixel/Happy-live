import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

/// The way from the agency's pages (the host's dollars card, the agency's wallet) to the withdrawal add-on (`withdrawal`): the add-on puts its door in the place `withdrawal.door`, an entry that loads the kinds of account the user may withdraw as; the screen is a
/// route of its own and takes the key of the kind to open on (the host's own earnings, or the agency's wallet). This feature names nothing else of it:
/// a build without the add-on (or with its switch closed) has no entry, and the withdraw button is not drawn. The wallet has no door: the dollars and their
/// withdrawal are the agencies' (owner, 2026-11-14).
abstract final class AgencyWithdrawalDoor {
  static const String _place = 'withdrawal.door';
  static const String _entry = 'withdrawal';

  /// The route the add-on registers for its screen.
  static const String route = '/withdrawal';

  /// The kinds of account the add-on lists (its keys): the host's own earnings, and the agency's wallet (what the old withdrawal tagged `source: agency`).
  static const String hostKind = 'host';
  static const String agencyKind = 'host_agency';

  static bool _opening = false;

  /// Whether the add-on is installed and open: the button that leads to it is drawn only then.
  static bool get open => Places.entry(_place, _entry) != null;

  /// Whether the server lists [kind] among the kinds of account this user may withdraw as (`GET withdrawal/kinds`). False without the add-on.
  static Future<bool> offers(String kind) async {
    final kinds = Places.entry(_place, _entry)?.get<Future<List<String>> Function()>('kinds');
    if (kinds == null) return false;
    return (await kinds()).contains(kind);
  }

  /// Opens the add-on on [kind]; [label] is the translated name of that account, which the add-on shows if the user has no such account. A second press while the first is still on its way opens nothing more.
  static Future<void> go(BuildContext context, {required String kind, String? label}) async {
    final entry = Places.entry(_place, _entry);
    if (entry == null || _opening) return;
    _opening = true;
    try {
      await entry.get<Future<void> Function()>('load')?.call();
    } finally {
      _opening = false;
    }
    if (context.mounted) await Navigator.of(context).pushNamed(route, arguments: {'kind': kind, if (label != null) 'label': label});
  }
}
