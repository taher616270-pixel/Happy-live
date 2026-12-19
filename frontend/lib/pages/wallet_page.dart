import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../payment_gateways/charge_agency_page.dart';
import '../theme/app_themes.dart';

/// المحفظة (wallet 1.26.1 + payment-gateways 1.10.186): تاب الكوينز
/// (الرصيد، قسم باقات البوابات، صف وكالة الشحن) وتاب الماس (رصيد
/// الماس/تحويل الماس إلى كوينز/سجل التحويلات)، وسجل الكوينز ببحث
/// و15 في الصفحة. بوابات الدفع إضافات منفصلة غير مركّبة، فالباقات
/// تظهر والشراء يرد بنص الحزمة؛ الشحن اليدوي ووكالة الشحن يعملان.
class WalletPage extends StatefulWidget {
  const WalletPage({super.key, required this.apiBase, required this.accessToken});

  final String apiBase;
  final String accessToken;

  @override
  State<WalletPage> createState() => _WalletPageState();
}

class _WalletPageState extends State<WalletPage> {
  bool _loading = true;
  String? _error;
  int _tab = 0;
  int _balance = 0;
  String _userCode = '';
  List<Map<String, dynamic>> _transactions = const [];
  List<Map<String, dynamic>> _gateways = const [];
  Map<String, dynamic>? _agency;
  int _diamonds = 0;
  int _diamondRate = 1;
  List<Map<String, dynamic>> _diamondLogs = const [];
  final TextEditingController _logSearch = TextEditingController();
  final TextEditingController _convertAmount = TextEditingController();

  Map<String, String> get _headers => {
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json',
      };

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _logSearch.dispose();
    _convertAmount.dispose();
    super.dispose();
  }

  Future<Map<String, dynamic>> _request(
      String method, String path, [Map<String, dynamic>? body]) async {
    final uri = Uri.parse('${widget.apiBase}$path');
    final response = method == 'GET'
        ? await http.get(uri, headers: _headers).timeout(
              const Duration(seconds: 20))
        : await http
            .post(uri, headers: _headers, body: jsonEncode(body ?? {}))
            .timeout(const Duration(seconds: 20));
    final decoded = jsonDecode(response.body);
    if ((response.statusCode != 200 && response.statusCode != 201) ||
        decoded is! Map ||
        decoded['ok'] != true) {
      throw Exception(decoded is Map
          ? (decoded['message'] ?? decoded['error'] ?? 'تعذر تنفيذ الطلب')
              .toString()
          : 'تعذر تنفيذ الطلب');
    }
    return Map<String, dynamic>.from(decoded);
  }

  List<Map<String, dynamic>> _list(dynamic value) => value is List
      ? value
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList()
      : const [];

  void _toast(Object error) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content: Text(error.toString().replaceFirst('Exception: ', ''))));
  }

  Future<void> _load() async {
    if (mounted) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final walletResponse = await http.get(
          Uri.parse('${widget.apiBase}/wallet'), headers: _headers);
      final wallet = Map<String, dynamic>.from(
          jsonDecode(walletResponse.body) as Map);
      final log = await _request('GET',
          '/coins-log?q=${Uri.encodeQueryComponent(_logSearch.text.trim())}');
      final payment = await _request('GET', '/coins/payment')
          .catchError((_) => <String, dynamic>{'gateways': const []});
      final agency = await _request('GET', '/agencies/get-info')
          .catchError((_) => <String, dynamic>{'agency': null});
      final diamonds = await _request('GET', '/wallets/user-diamonds')
          .catchError((_) => <String, dynamic>{});
      final diamondLog = await _request('GET', '/wallets/user-diamonds/log')
          .catchError((_) => <String, dynamic>{'logs': const []});
      if (!mounted) return;
      setState(() {
        _balance = (wallet['balance'] as num?)?.toInt() ?? 0;
        _userCode = (wallet['userCode'] ?? '').toString();
        _transactions = _list(log['logs']);
        _gateways = _list(payment['gateways']);
        _agency = agency['agency'] is Map
            ? Map<String, dynamic>.from(agency['agency'] as Map)
            : null;
        _diamonds = (diamonds['diamonds'] as num?)?.toInt() ?? 0;
        _diamondRate = (diamonds['rate'] as num?)?.toInt() ?? 1;
        _diamondLogs = _list(diamondLog['logs']);
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _buy(Map<String, dynamic> gateway,
      Map<String, dynamic> package) async {
    try {
      await _request('POST', '/coins/buyCoins', {
        'gateway': gateway['type'],
        'coin_id': package['id'],
      });
    } catch (error) {
      _toast(error);
    }
  }

  Future<void> _convertDiamonds() async {
    final amount = int.tryParse(_convertAmount.text.trim()) ?? 0;
    if (amount <= 0) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('تأكيد التحويل'),
        content: Text(
            'تحويل $amount ماس إلى ${amount * _diamondRate} كوينز؟'),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('إلغاء')),
          ElevatedButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('تحويل الماس إلى كوينز')),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await _request('POST', '/wallets/user-diamonds/convert',
          {'amount': amount});
      _convertAmount.clear();
      await _load();
    } catch (error) {
      _toast(error);
    }
  }

  String _date(dynamic value) {
    final parsed = DateTime.tryParse((value ?? '').toString());
    if (parsed == null) return '—';
    final d = parsed.toLocal();
    String two(int n) => n.toString().padLeft(2, '0');
    return '${d.year}/${two(d.month)}/${two(d.day)}  ${two(d.hour)}:${two(d.minute)}';
  }

  String _fmt(int value) => value
      .toString()
      .replaceAllMapped(RegExp(r'\B(?=(\d{3})+(?!\d))'), (m) => ',');

  Widget _coinsTab() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Container(
          padding: const EdgeInsets.all(22),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(22),
            gradient: LinearGradient(
              begin: Alignment.topRight,
              end: Alignment.bottomLeft,
              colors: [HL.primary, HL.secondary],
            ),
            border: Border.all(color: HL.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(children: [
                Image.asset('assets/wallet/wallet.webp',
                    width: 24, height: 24),
                const SizedBox(width: 9),
                Text('الكوينز',
                    style: TextStyle(
                        color: HL.onPrimary.withValues(alpha: 0.85),
                        fontSize: 13,
                        fontWeight: FontWeight.w700)),
                const Spacer(),
                IconButton(
                  onPressed: _load,
                  icon: Image.asset('assets/wallet/refresh-icon.png',
                      width: 20, height: 20),
                  tooltip: 'تحديث',
                ),
              ]),
              const SizedBox(height: 8),
              Row(children: [
                Text(_fmt(_balance),
                    style: TextStyle(
                        color: HL.onPrimary,
                        fontSize: 34,
                        fontWeight: FontWeight.w900)),
                const SizedBox(width: 9),
                Image.asset('assets/wallet/coin.png',
                    width: 28, height: 28),
              ]),
              if (_userCode.isNotEmpty) ...[
                const SizedBox(height: 8),
                Text('معرّف الحساب: $_userCode',
                    style: TextStyle(
                        color: HL.onPrimary.withValues(alpha: 0.8),
                        fontSize: 11,
                        fontWeight: FontWeight.w700)),
              ],
            ],
          ),
        ),
        const SizedBox(height: 16),
        ListTile(
          tileColor: HL.card,
          shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
              side: BorderSide(color: HL.border)),
          leading: Image.asset(
              'assets/payment_gateways/charge_agency.webp',
              width: 34,
              height: 34),
          title: const Text('وكالة الشحن',
              style: TextStyle(fontWeight: FontWeight.w800)),
          subtitle: Text(_agency == null
              ? 'اشحن رصيدك عبر وكيل شحن'
              : 'رصيد الوكالة: ${_fmt((_agency!['balance'] as num?)?.toInt() ?? 0)}'),
          trailing: const Icon(Icons.chevron_left_rounded),
          onTap: () async {
            await Navigator.of(context).push<void>(MaterialPageRoute(
              builder: (_) => ChargeAgencyPage(
                  apiBase: widget.apiBase,
                  accessToken: widget.accessToken),
            ));
            await _load();
          },
        ),
        const SizedBox(height: 18),
        Text('باقات الشحن',
            style: TextStyle(
                color: HL.text, fontSize: 17, fontWeight: FontWeight.w900)),
        const SizedBox(height: 8),
        if (_gateways.isEmpty)
          Text('لا توجد بوابات شحن مفتوحة حاليًا؛ الشحن اليدوي ووكالة الشحن متاحان.',
              style: TextStyle(color: HL.textSecondary))
        else
          for (final gateway in _gateways) ...[
            Text('${gateway['name'] ?? gateway['type'] ?? ''}',
                style: TextStyle(
                    color: HL.text, fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            for (final package in _list(gateway['packages']))
              ListTile(
                tileColor: HL.card,
                shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(14),
                    side: BorderSide(color: HL.border)),
                leading: Image.asset('assets/payment_gateways/charge_coin.png',
                    width: 30, height: 30),
                title: Text(
                    '+${_fmt(((package['coins'] as num?)?.toInt() ?? 0) + ((package['bonusCoins'] as num?)?.toInt() ?? 0))} كوينز'),
                subtitle: Text(
                    '${package['price'] ?? 0} ${package['currency'] ?? ''}'),
                trailing: ElevatedButton(
                  onPressed: () => _buy(gateway, package),
                  child: const Text('شراء'),
                ),
              ),
            const SizedBox(height: 10),
          ],
        const SizedBox(height: 10),
        Row(children: [
          Expanded(
              child: Text('سجل الكوينز',
                  style: TextStyle(
                      color: HL.text,
                      fontSize: 17,
                      fontWeight: FontWeight.w900))),
        ]),
        const SizedBox(height: 8),
        TextField(
          controller: _logSearch,
          decoration: InputDecoration(
            hintText: 'بحث بنوع الحركة أو اسم العنصر',
            prefixIcon: const Icon(Icons.search_rounded),
            suffixIcon: IconButton(
              icon: const Icon(Icons.arrow_forward_rounded),
              onPressed: _load,
            ),
          ),
          onSubmitted: (_) => _load(),
        ),
        const SizedBox(height: 10),
        if (_transactions.isEmpty)
          Text('لا توجد حركات حتى الآن',
              style: TextStyle(color: HL.textSecondary))
        else
          for (final item in _transactions)
            Container(
              margin: const EdgeInsets.only(bottom: 9),
              padding:
                  const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
              decoration: BoxDecoration(
                  color: HL.card,
                  borderRadius: BorderRadius.circular(15),
                  border: Border.all(color: HL.border)),
              child: Row(children: [
                Image.asset('assets/wallet/coin.png',
                    width: 26, height: 26),
                const SizedBox(width: 11),
                Expanded(
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                      Text(
                          '${item['description'] ?? item['type'] ?? 'حركة رصيد'}',
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                              color: HL.text,
                              fontSize: 12,
                              fontWeight: FontWeight.w800)),
                      const SizedBox(height: 4),
                      Text(_date(item['createdAt']),
                          style: TextStyle(
                              color: HL.textSecondary, fontSize: 10)),
                    ])),
                Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(
                          '${((item['amount'] as num?)?.toInt() ?? 0) >= 0 ? '+' : ''}${_fmt((item['amount'] as num?)?.toInt() ?? 0)}',
                          style: TextStyle(
                              color: ((item['amount'] as num?)?.toInt() ?? 0) >= 0
                                  ? HL.primary
                                  : const Color(0xFFE53E4D),
                              fontWeight: FontWeight.w900,
                              fontSize: 14)),
                      const SizedBox(height: 4),
                      Text(
                          'الرصيد ${_fmt((item['balanceAfter'] as num?)?.toInt() ?? 0)}',
                          style: TextStyle(
                              color: HL.textSecondary, fontSize: 10)),
                    ]),
              ]),
            ),
      ],
    );
  }

  Widget _diamondsTab() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Container(
          padding: const EdgeInsets.all(22),
          decoration: BoxDecoration(
            color: HL.card,
            borderRadius: BorderRadius.circular(22),
            border: Border.all(color: HL.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(children: [
                Image.asset('assets/wallet/user_diamond.png',
                    width: 26, height: 26),
                const SizedBox(width: 9),
                Text('رصيد الماس',
                    style: TextStyle(
                        color: HL.textSecondary,
                        fontSize: 13,
                        fontWeight: FontWeight.w700)),
              ]),
              const SizedBox(height: 10),
              Row(children: [
                Text(_fmt(_diamonds),
                    style: TextStyle(
                        color: HL.text,
                        fontSize: 34,
                        fontWeight: FontWeight.w900)),
                const SizedBox(width: 9),
                Image.asset('assets/wallet/diamonds_icon.png',
                    width: 28, height: 28),
              ]),
              const SizedBox(height: 6),
              Text('كل ماس = $_diamondRate كوينز',
                  style: TextStyle(color: HL.textSecondary, fontSize: 12)),
            ],
          ),
        ),
        const SizedBox(height: 16),
        TextField(
          controller: _convertAmount,
          keyboardType: TextInputType.number,
          decoration: const InputDecoration(
              hintText: 'عدد الماس', labelText: 'تحويل الماس إلى كوينز'),
        ),
        const SizedBox(height: 10),
        ElevatedButton(
          onPressed: _convertDiamonds,
          child: const Text('تحويل الماس إلى كوينز'),
        ),
        const SizedBox(height: 18),
        Text('سجل التحويلات',
            style: TextStyle(
                color: HL.text, fontSize: 17, fontWeight: FontWeight.w900)),
        const SizedBox(height: 8),
        if (_diamondLogs.isEmpty)
          Text('لا توجد تحويلات حتى الآن',
              style: TextStyle(color: HL.textSecondary))
        else
          for (final item in _diamondLogs)
            ListTile(
              tileColor: HL.card,
              shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(14),
                  side: BorderSide(color: HL.border)),
              leading: Image.asset('assets/wallet/dimond_icon.png',
                  width: 26, height: 26),
              title: Text(
                  '${item['amount'] ?? 0} ماس ← ${item['coins'] ?? 0} كوينز'),
              subtitle: Text(_date(item['createdAt'])),
            ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(
          backgroundColor: HL.header,
          foregroundColor: HL.text,
          elevation: 0,
          centerTitle: true,
          title: const Text('المحفظة',
              style: TextStyle(fontWeight: FontWeight.w900)),
        ),
        body: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(18, 16, 18, 30),
            children: [
              Row(
                children: [
                  ChoiceChip(
                    label: const Text('الكوينز'),
                    selected: _tab == 0,
                    onSelected: (_) => setState(() => _tab = 0),
                  ),
                  const SizedBox(width: 8),
                  ChoiceChip(
                    label: const Text('الماس'),
                    selected: _tab == 1,
                    onSelected: (_) => setState(() => _tab = 1),
                  ),
                ],
              ),
              const SizedBox(height: 16),
              if (_loading)
                const Padding(
                  padding: EdgeInsets.all(30),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (_error != null)
                Column(children: [
                  Text(_error!, textAlign: TextAlign.center),
                  TextButton(
                      onPressed: _load, child: const Text('إعادة المحاولة')),
                ])
              else
                _tab == 0 ? _coinsTab() : _diamondsTab(),
            ],
          ),
        ),
      ),
    );
  }
}
