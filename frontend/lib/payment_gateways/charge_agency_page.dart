import 'dart:convert';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import '../theme/app_themes.dart';

/// وكالة الشحن (payment-gateways 1.10.186): الرئيسية، عن الوكالة،
/// طرق الدفع (حتى 20)، اشحن رصيدك (تحويل يدوي بإيصال)، شحن لمستخدم،
/// سحب الوكالة، وطلباتي. النصوص والأيقونات من الحزمة كما أُرسلت.
class ChargeAgencyPage extends StatefulWidget {
  const ChargeAgencyPage(
      {super.key, required this.apiBase, required this.accessToken});

  final String apiBase;
  final String accessToken;

  @override
  State<ChargeAgencyPage> createState() => _ChargeAgencyPageState();
}

class _ChargeAgencyPageState extends State<ChargeAgencyPage> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic>? _agency;
  bool _isAgent = false;
  List<Map<String, dynamic>> _methods = const [];
  List<Map<String, dynamic>> _agents = const [];
  List<Map<String, dynamic>> _history = const [];
  List<Map<String, dynamic>> _topupRequests = const [];
  List<Map<String, dynamic>> _withdrawRequests = const [];
  final TextEditingController _agentSearch = TextEditingController();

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
    _agentSearch.dispose();
    super.dispose();
  }

  Future<Map<String, dynamic>> _request(
      String method, String path, [Map<String, dynamic>? body]) async {
    final uri = Uri.parse('${widget.apiBase}$path');
    final response = method == 'GET'
        ? await http.get(uri, headers: _headers).timeout(
              const Duration(seconds: 20))
        : method == 'DELETE'
            ? await http.delete(uri, headers: _headers).timeout(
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
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final info = await _request('GET', '/agencies/get-info');
      final agents = await _request('GET',
          '/agencies/search-agent?q=${Uri.encodeQueryComponent(_agentSearch.text.trim())}');
      if (!mounted) return;
      setState(() {
        _agency = info['agency'] is Map
            ? Map<String, dynamic>.from(info['agency'] as Map)
            : null;
        _isAgent = info['isAgent'] == true;
        _methods = _list(info['paymentMethods']);
        _agents = _list(agents['agencies']);
      });
      if (_isAgent) {
        final history = await _request('GET', '/agencies/charge-agent-history')
            .catchError((_) => <String, dynamic>{'history': const []});
        final topup = await _request('GET', '/agencies/topup/requests')
            .catchError((_) => <String, dynamic>{'requests': const []});
        final withdraw = await _request('GET', '/agencies/withdraw/requests')
            .catchError((_) => <String, dynamic>{'requests': const []});
        if (!mounted) return;
        setState(() {
          _history = _list(history['history']);
          _topupRequests = _list(topup['requests']);
          _withdrawRequests = _list(withdraw['requests']);
        });
      }
      if (mounted) setState(() => _loading = false);
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  String _fmt(dynamic value) => ((value as num?)?.toInt() ?? 0)
      .toString()
      .replaceAllMapped(RegExp(r'\B(?=(\d{3})+(?!\d))'), (m) => ',');

  Future<void> _formDialog(
    String title,
    List<(String, String)> fields,
    Future<void> Function(Map<String, String>) onSubmit,
  ) async {
    final controllers = {
      for (final field in fields) field.$1: TextEditingController()
    };
    final sent = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(title),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final field in fields)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: TextField(
                    controller: controllers[field.$1],
                    decoration: InputDecoration(labelText: field.$2),
                  ),
                ),
            ],
          ),
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('إلغاء')),
          ElevatedButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('إرسال طلب')),
        ],
      ),
    );
    if (sent != true) return;
    try {
      await onSubmit({
        for (final entry in controllers.entries)
          entry.key: entry.value.text.trim()
      });
      await _load();
    } catch (error) {
      _toast(error);
    }
  }

  Future<String?> _pickReceipt() async {
    final picked = await ImagePicker()
        .pickImage(source: ImageSource.gallery, imageQuality: 85);
    if (picked == null) return null;
    final bytes = await picked.readAsBytes();
    final authResponse = await http.get(
      Uri.parse('${widget.apiBase}/imagekit/auth'),
      headers: {'Authorization': 'Bearer ${widget.accessToken}'},
    );
    if (authResponse.statusCode != 200) {
      throw Exception('خدمة رفع الصور غير مكتملة الإعداد.');
    }
    final auth = jsonDecode(authResponse.body) as Map<String, dynamic>;
    final request = http.MultipartRequest(
        'POST', Uri.parse('https://upload.imagekit.io/api/v1/files/upload'));
    request.fields.addAll({
      'publicKey': auth['publicKey'].toString(),
      'token': auth['token'].toString(),
      'expire': auth['expire'].toString(),
      'signature': auth['signature'].toString(),
      'fileName':
          'happy-live-receipt-${DateTime.now().millisecondsSinceEpoch}.jpg',
      'useUniqueFileName': 'true',
      'folder': '/happy-live/receipts',
    });
    request.files.add(http.MultipartFile.fromBytes(
        'file', Uint8List.fromList(bytes),
        filename: 'receipt.jpg'));
    final streamed = await request.send().timeout(const Duration(seconds: 60));
    final response = await http.Response.fromStream(streamed);
    final data = jsonDecode(response.body);
    if (data is! Map || data['url'] is! String) {
      throw Exception('تعذر رفع الإيصال');
    }
    return data['url'] as String;
  }

  Widget _section(String title, List<Widget> children) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SizedBox(height: 18),
        Text(title,
            style: TextStyle(
                color: HL.text, fontSize: 17, fontWeight: FontWeight.w900)),
        const SizedBox(height: 8),
        ...children,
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
          title: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Image.asset('assets/payment_gateways/charge_agency.webp',
                  width: 24, height: 24),
              const SizedBox(width: 8),
              const Text('وكالة الشحن',
                  style: TextStyle(fontWeight: FontWeight.w900)),
            ],
          ),
        ),
        body: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(18, 16, 18, 30),
            children: [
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
              else ...[
                if (_isAgent && _agency != null) ...[
                  Container(
                    padding: const EdgeInsets.all(20),
                    decoration: BoxDecoration(
                      color: HL.card,
                      borderRadius: BorderRadius.circular(20),
                      border: Border.all(color: HL.border),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(children: [
                          Image.asset(
                              'assets/payment_gateways/info_charge_agency.png',
                              width: 30,
                              height: 30),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Text('${_agency!['name'] ?? 'وكالتي'}',
                                style: TextStyle(
                                    color: HL.text,
                                    fontSize: 18,
                                    fontWeight: FontWeight.w900)),
                          ),
                          if (_agency!['isTrusted'] == true)
                            const Chip(label: Text('موثّقة')),
                        ]),
                        const SizedBox(height: 12),
                        Text(
                            'الرصيد المتاح للبيع: ${_fmt(_agency!['balance'])} كوينز',
                            style: TextStyle(color: HL.text)),
                        Text(
                            'كوينز معلّقة للسحب: ${_fmt(_agency!['pendingCoins'])}',
                            style: TextStyle(color: HL.textSecondary)),
                        if ('${_agency!['country'] ?? ''}'.isNotEmpty)
                          Text('الدولة: ${_agency!['country']}',
                              style: TextStyle(color: HL.textSecondary)),
                      ],
                    ),
                  ),
                  const SizedBox(height: 14),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      ElevatedButton.icon(
                        onPressed: () => _formDialog(
                          'شحن لمستخدم',
                          const [
                            ('userId', 'معرف المستخدم'),
                            ('coins', 'عدد الكوينز'),
                            ('note', 'أضف ملاحظة'),
                          ],
                          (values) async {
                            await _request(
                                'POST', '/agencies/charge_co_for_users', {
                              'user_id': values['userId'],
                              'coins': int.tryParse(values['coins'] ?? '') ?? 0,
                              'note': values['note'],
                              'idempotencyKey':
                                  'agency-${DateTime.now().microsecondsSinceEpoch}',
                            });
                            _toast('تم الشحن للمستخدم');
                          },
                        ),
                        icon: Image.asset(
                            'assets/payment_gateways/charge_coin.png',
                            width: 20,
                            height: 20),
                        label: const Text('شحن لمستخدم'),
                      ),
                      ElevatedButton(
                        onPressed: () => _formDialog(
                          'اشحن رصيدك',
                          const [
                            ('coins', 'عدد الكوينز'),
                            ('price', 'المبلغ المدفوع'),
                          ],
                          (values) async {
                            final receipt = await _pickReceipt();
                            if (receipt == null) {
                              throw Exception('إيصال التحويل إلزامي');
                            }
                            await _request(
                                'POST', '/agencies/topup/requests', {
                              'coins': int.tryParse(values['coins'] ?? '') ?? 0,
                              'price':
                                  double.tryParse(values['price'] ?? '') ?? 0,
                              'receipt_url': receipt,
                            });
                            _toast('تم إرسال طلب الشحن');
                          },
                        ),
                        child: const Text('اشحن رصيدك'),
                      ),
                      ElevatedButton(
                        onPressed: () => _formDialog(
                          'سحب الوكالة',
                          const [('coins', 'عدد الكوينز')],
                          (values) async {
                            await _request(
                                'POST', '/agencies/withdraw/requests', {
                              'coins': int.tryParse(values['coins'] ?? '') ?? 0,
                            });
                            _toast('تم إرسال طلب السحب');
                          },
                        ),
                        child: const Text('سحب'),
                      ),
                      OutlinedButton(
                        onPressed: () => _formDialog(
                          'بيانات الوكالة',
                          const [
                            ('name', 'اسم الوكالة'),
                            ('country', 'اختر الدولة'),
                          ],
                          (values) async {
                            await _request('POST', '/agencies/update-info',
                                values);
                            _toast('تم حفظ بيانات الوكالة');
                          },
                        ),
                        child: const Text('عن الوكالة'),
                      ),
                    ],
                  ),
                  _section('طرق الدفع', [
                    if (_methods.isEmpty)
                      Text('لا توجد طرق دفع بعد',
                          style: TextStyle(color: HL.textSecondary)),
                    for (final method in _methods)
                      ListTile(
                        tileColor: HL.card,
                        shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(14),
                            side: BorderSide(color: HL.border)),
                        title: Text('${method['name'] ?? ''}'),
                        subtitle: Text('${method['details'] ?? ''}'),
                        trailing: IconButton(
                          icon: const Icon(Icons.delete_outline_rounded),
                          onPressed: () async {
                            try {
                              await _request('DELETE',
                                  '/agencies/payment-methods/${method['id']}');
                              await _load();
                            } catch (error) {
                              _toast(error);
                            }
                          },
                        ),
                      ),
                    const SizedBox(height: 8),
                    OutlinedButton(
                      onPressed: () => _formDialog(
                        'إضافة طريقة دفع',
                        const [
                          ('name', 'اسم الطريقة'),
                          ('details', 'بيانات التحويل'),
                        ],
                        (values) async {
                          await _request(
                              'POST', '/agencies/payment-methods', values);
                        },
                      ),
                      child: const Text('إضافة طريقة دفع'),
                    ),
                  ]),
                  _section('طلباتي', [
                    for (final request in _topupRequests)
                      ListTile(
                        tileColor: HL.card,
                        title: Text(
                            'شحن ${_fmt(request['coins'])} كوينز — ${request['status']}'),
                        subtitle: Text('${request['rejectReason'] ?? ''}'),
                      ),
                    for (final request in _withdrawRequests)
                      ListTile(
                        tileColor: HL.card,
                        title: Text(
                            'سحب ${_fmt(request['coins'])} كوينز — ${request['status']}'),
                        subtitle: Text('${request['rejectReason'] ?? ''}'),
                      ),
                    if (_topupRequests.isEmpty && _withdrawRequests.isEmpty)
                      Text('لا توجد طلبات بعد',
                          style: TextStyle(color: HL.textSecondary)),
                  ]),
                  _section('سجل الشحن', [
                    if (_history.isEmpty)
                      Text('لا توجد حركات بعد',
                          style: TextStyle(color: HL.textSecondary)),
                    for (final item in _history)
                      ListTile(
                        tileColor: HL.card,
                        title: Text(
                            '${item['targetName'] ?? item['kind'] ?? ''}'),
                        trailing: Text('${item['amount'] ?? 0}'),
                      ),
                  ]),
                ],
                _section('وكالات الشحن', [
                  TextField(
                    controller: _agentSearch,
                    decoration: InputDecoration(
                      hintText: 'ابحث عن وكالة أو دولة',
                      prefixIcon: const Icon(Icons.search_rounded),
                      suffixIcon: IconButton(
                        icon: const Icon(Icons.arrow_forward_rounded),
                        onPressed: _load,
                      ),
                    ),
                    onSubmitted: (_) => _load(),
                  ),
                  const SizedBox(height: 10),
                  if (_agents.isEmpty)
                    Text('لا توجد وكالات شحن متاحة حاليًا',
                        style: TextStyle(color: HL.textSecondary)),
                  for (final agent in _agents)
                    ListTile(
                      tileColor: HL.card,
                      shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(14),
                          side: BorderSide(color: HL.border)),
                      leading: Image.asset(
                          'assets/payment_gateways/charge_agency.webp',
                          width: 34,
                          height: 34),
                      title: Text('${agent['name'] ?? agent['ownerName'] ?? ''}'),
                      subtitle: Text(
                          '${agent['country'] ?? ''} — اتفقا على المبلغ وطريقة الدفع، وتواصل مع مالك الوكالة عبر الدردشة'),
                      trailing: agent['isTrusted'] == true
                          ? const Chip(label: Text('موثّقة'))
                          : null,
                    ),
                ]),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
