import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// The old salary withdrawal is gone: the app asks the server for a withdrawal only through the withdrawal add-on
/// (`api/withdrawal/*`). No file of lib may name a route of the old one: `salary-transaction/*` (and `salary-transaction-agent/*`),
/// `earning-withdrawal/*`, the agent earning routes, the host-to-agency transfer (`transfer-salary`, `transfer-earnings`), the host
/// requests (`host-requests`, `host-action`) and the old `wallets/withdraw` pair (`wallets/withdraw`, `wallets/withdraw-methods`, and a bare
/// `withdraw-methods`). An installed app that still asks one gets the server's "update the app" answer; a new build must not ask at all.
///
/// The text is read the way it reaches Dio, not the way it is laid out: lower-cased, with the quotes, the `+` of a concatenation and every space and line
/// break taken out, and an interpolation (`${...}`, `$name`) as a `~` that a route may end in. So a route split over two literals or two lines, written
/// in capitals, or ended by an interpolation (`salary-$kind`) is found too.
const oldRoutes = <String>[
  'salary-transaction',
  'salary-~',
  'earning-withdrawal',
  'earning-~',
  'agent-earning',
  'agent-salary',
  'transfer-salary',
  'transfer-earnings',
  'host-requests',
  'host-action',
  'withdraw-methods',
  'wallets/withdraw',
  'wallets/~',
];

String _asDioSeesIt(String text) =>
    text.toLowerCase().replaceAll(RegExp(r'\$\{[^}]*\}|\$[a-z_]\w*'), '~').replaceAll(RegExp(r'''['"+\s]'''), '');

/// The old routes [sources] (path -> text) name, as `path route`.
List<String> oldRouteCalls(Map<String, String> sources) {
  final found = <String>[];
  for (final e in sources.entries) {
    final text = _asDioSeesIt(e.value);
    for (final route in oldRoutes) {
      if (text.contains(route)) found.add('${e.key} $route');
    }
  }
  return found;
}

Map<String, String> _lib() => {
      for (final f in Directory('lib').listSync(recursive: true).whereType<File>().where((f) => f.path.endsWith('.dart') && !f.uri.pathSegments.last.startsWith('zz_')))
        f.path.replaceAll(r'\', '/'): f.readAsStringSync(),
    };

void main() {
  test('no file of lib names a route of the old salary withdrawal', () {
    expect(oldRouteCalls(_lib()), isEmpty, reason: 'the withdrawal is api/withdrawal, through the withdrawal add-on');
  });

  test('the scan sees each old route in the shapes the app wrote them, and not the new withdrawal', () {
    const base = r'${EndPoints.baseURL}';
    final bad = {
      'a.dart': '"$base/salary-transaction/add-request"',
      'b.dart': "'$base/salary-transaction-agent/add-request'",
      'c.dart': '"$base/earning-withdrawal/get-requests"',
      'd.dart': '"$base/agent-earning-withdrawal-requests"',
      'e.dart': '"$base/agent-salary/x"',
      'f.dart': '"$base/transfer-salary"',
      'g.dart': '"$base/transfer-earnings"',
      'h.dart': '"$base/host-requests"',
      'i.dart': '"$base/host-action"',
      'j.dart': '"$base/wallets/withdraw"',
      'k.dart': '"$base/wallets/withdraw-methods"',
    };
    // each route alone: a rule removed from the list loses its file
    for (final MapEntry(:key, :value) in bad.entries) {
      expect(oldRouteCalls({key: value}), isNotEmpty, reason: key);
    }
    for (final route in oldRoutes.where((r) => !r.contains('~'))) {
      expect(oldRouteCalls({'x.dart': '"/$route"'}), isNotEmpty, reason: route);
    }
  });

  test('the scan sees the shapes that hide a route: split, joined by +, over two lines, in capitals, ended by an interpolation, bare', () {
    final shapes = {
      'split': '"/salary-" + "transaction/add-request"',
      'two lines': '"/salary-"\n    "transaction"',
      'concat over lines': "'/wallets/' +\n      'withdraw'",
      'capitals': '"/Salary-Transaction/Add-Request"',
      'upper wallets': '"/WALLETS/WITHDRAW"',
      'interpolated end': r'"/salary-$kind/add-request"',
      'braces end': r'"/earning-${type}"',
      'bare methods': '"/withdraw-methods"',
      'host action split': '"/host-" "action"',
      'wallets then interpolation': r'"/wallets/${path}"',
    };
    for (final MapEntry(:key, :value) in shapes.entries) {
      expect(oldRouteCalls({'$key.dart': value}), isNotEmpty, reason: key);
    }
  });

  test('the new withdrawal and the routes that only look alike are not found', () {
    const base = r'${EndPoints.baseURL}';
    final fine = {
      'a.dart': '"$base/withdrawal/kinds"',
      'b.dart': '"$base/withdrawal/requests"',
      'c.dart': '"$base/bd/wallet"',
      'd.dart': '"$base/agencies/charge_to"',
      'e.dart': '"$base/wallet"',
      'f.dart': '"$base/channels/\$id/transfer-ownership"',
      'g.dart': '"$base/withdrawal/methods"',
    };
    expect(oldRouteCalls(fine), isEmpty);
  });
}
