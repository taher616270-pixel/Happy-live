import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;

import '../pages/wallet_page.dart';
import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';
import '../widgets/room_gift_sheet.dart';
import '../word_filter/word_filter.dart';
import 'agora_live_bridge.dart';

/// Live 1.0.112 — تاب «لايف»: قائمة البث (متابعة/رائج/عالمي/
/// المتابَعون/الأصدقاء)، زر «ابدأ البث الآن» بأيقونة الحزمة، وغرفة
/// البث (فيديو، شات «قل شيئًا...»، قلوب، هدايا، مشاركة، مشرفون،
/// حظر/فك الحظر، بلاغ، إنهاء البث). محرك الحزمة UTD Stream؛ على
/// الويب يعمل على محرك المشروع الحالي Agora بنفس الواجهة والعقد.
const _apiBase = String.fromEnvironment('HAPPY_LIVE_API_BASE',
    defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1');

class LivePage extends StatefulWidget {
  const LivePage({super.key, required this.accessToken});
  final String accessToken;
  @override
  State<LivePage> createState() => _LivePageState();
}

class _LivePageState extends State<LivePage> {
  static const _tabs = [
    ('follow', 'متابعة'),
    ('trend', 'رائج'),
    ('global', 'عالمي'),
    ('following', 'المتابَعون'),
    ('friends', 'الأصدقاء'),
  ];
  int _tab = 1;
  List<Map<String, dynamic>> _streams = const [];
  bool _loading = true;
  bool _showVoiceRooms = false;

  Map<String, String> get _headers => {
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json',
      };

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    final path = switch (_tabs[_tab].$1) {
      'following' || 'follow' => '/live/streams/followed',
      'friends' => '/live/streams/friends',
      _ => '/live/streams',
    };
    try {
      final results = await Future.wait([
        http
            .get(Uri.parse('$_apiBase$path'), headers: _headers)
            .timeout(const Duration(seconds: 15)),
        http
            .get(Uri.parse('$_apiBase/live/streams/options'),
                headers: _headers)
            .timeout(const Duration(seconds: 15)),
      ]);
      final d = jsonDecode(results[0].body);
      final o = jsonDecode(results[1].body);
      if (mounted) {
        setState(() {
          _streams = [
            for (final e in ((d is Map ? d['data'] : null) as List? ?? const []))
              Map<String, dynamic>.from(e as Map)
          ];
          _showVoiceRooms =
              o is Map && (o['data'] as Map?)?['show_voice_rooms'] == true;
        });
      }
    } catch (_) {/* تبقى القائمة كما هي */}
    if (mounted) setState(() => _loading = false);
  }

  Future<void> _startLive() async {
    final title = TextEditingController();
    final intro = TextEditingController();
    final go = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => Directionality(
        textDirection: TextDirection.rtl,
        child: Padding(
          padding: EdgeInsets.fromLTRB(
              20, 20, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Text('إعدادات البث',
                style: TextStyle(
                    color: HL.text, fontSize: 18, fontWeight: FontWeight.w900)),
            const SizedBox(height: 14),
            TextField(
                controller: title,
                maxLength: 100,
                decoration: const InputDecoration(labelText: 'اسم البث')),
            TextField(
                controller: intro,
                maxLength: 500,
                decoration: const InputDecoration(
                    labelText: 'مقدمة البث',
                    hintText: 'مثال: أهلًا بالجميع، تفضلوا...')),
            const SizedBox(height: 10),
            FilledButton(
                onPressed: () => Navigator.of(ctx).pop(true),
                child: const Text('ابدأ البث الآن')),
          ]),
        ),
      ),
    );
    if (go != true || !mounted) return;
    try {
      final r = await http
          .post(Uri.parse('$_apiBase/live/streams'),
              headers: _headers,
              body: jsonEncode({'title': title.text, 'intro': intro.text}))
          .timeout(const Duration(seconds: 15));
      final d = jsonDecode(r.body);
      final stream = d is Map ? d['data'] : null;
      if (stream is! Map) throw Exception('تعذر بدء البث');
      if (!mounted) return;
      await Navigator.of(context).push(MaterialPageRoute<void>(
          builder: (_) => LiveRoomPage(
              accessToken: widget.accessToken,
              stream: Map<String, dynamic>.from(stream),
              isHost: true)));
      _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(e.toString().replaceFirst('Exception: ', ''))));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(
          backgroundColor: HL.header,
          foregroundColor: HL.onHeader,
          title: const Text('لايف'),
          actions: [
            IconButton(
                onPressed: _startLive,
                tooltip: 'ابدأ البث',
                icon: Image.asset('assets/live/start_live_broadcast.webp',
                    width: 30, height: 30)),
          ],
        ),
        body: Column(children: [
          SizedBox(
            height: 46,
            child: ListView(
              scrollDirection: Axis.horizontal,
              children: [
                for (var i = 0; i < _tabs.length; i++)
                  TextButton(
                    onPressed: () {
                      setState(() => _tab = i);
                      _load();
                    },
                    child: Text(_tabs[i].$2,
                        style: TextStyle(
                            color: _tab == i ? HL.primary : HL.textSecondary,
                            fontWeight: _tab == i
                                ? FontWeight.w900
                                : FontWeight.w600,
                            fontSize: _tab == i ? 17 : 15)),
                  ),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _streams.isEmpty
                    ? Center(
                        child: Column(mainAxisSize: MainAxisSize.min, children: [
                          Image.asset('assets/live/start_live_broadcast.webp',
                              width: 84, height: 84),
                          const SizedBox(height: 14),
                          Text('لا يوجد بث مباشر الآن',
                              style: TextStyle(
                                  color: HL.text,
                                  fontSize: 18,
                                  fontWeight: FontWeight.w900)),
                          const SizedBox(height: 6),
                          Text('عندما يبدأ أحدهم البث سيظهر هنا',
                              style: TextStyle(color: HL.textSecondary)),
                          const SizedBox(height: 18),
                          FilledButton(
                              onPressed: _startLive,
                              child: const Text('ابدأ البث الآن')),
                        ]),
                      )
                    : RefreshIndicator(
                        onRefresh: _load,
                        child: GridView.builder(
                          padding: const EdgeInsets.all(12),
                          gridDelegate:
                              const SliverGridDelegateWithFixedCrossAxisCount(
                                  crossAxisCount: 2,
                                  mainAxisSpacing: 12,
                                  crossAxisSpacing: 12,
                                  childAspectRatio: .78),
                          itemCount: _streams.length,
                          itemBuilder: (_, i) => _card(_streams[i]),
                        ),
                      ),
          ),
          if (_showVoiceRooms)
            Padding(
              padding: const EdgeInsets.all(10),
              child: Text('الغرف الصوتية الشغالة تظهر في تبويب حفلة',
                  style: TextStyle(color: HL.textSecondary)),
            ),
        ]),
      ),
    );
  }

  Widget _card(Map<String, dynamic> s) {
    final owner = Map<String, dynamic>.from(s['owner'] as Map? ?? const {});
    final cover = (s['cover'] ?? owner['avatar'] ?? '').toString();
    return GestureDetector(
      onTap: () async {
        await Navigator.of(context).push(MaterialPageRoute<void>(
            builder: (_) => LiveRoomPage(
                accessToken: widget.accessToken, stream: s, isHost: false)));
        _load();
      },
      child: Container(
        decoration: BoxDecoration(
            color: HL.card,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: HL.border)),
        clipBehavior: Clip.antiAlias,
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(
            child: Stack(fit: StackFit.expand, children: [
              cover.isEmpty
                  ? Container(
                      color: HL.surfaceAlt,
                      child: Icon(Icons.videocam, color: HL.faint, size: 44))
                  : HappyNetworkImage(
                      cover,
                      fit: BoxFit.cover,
                      errorBuilder: (_, __, ___) => Container(
                          color: HL.surfaceAlt,
                          child:
                              Icon(Icons.videocam, color: HL.faint, size: 44))),
              PositionedDirectional(
                top: 8,
                start: 8,
                child: Container(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                  decoration: BoxDecoration(
                      color: Colors.red,
                      borderRadius: BorderRadius.circular(8)),
                  child: const Text('مباشر',
                      style: TextStyle(
                          color: Colors.white,
                          fontSize: 11,
                          fontWeight: FontWeight.w900)),
                ),
              ),
            ]),
          ),
          Padding(
            padding: const EdgeInsets.all(10),
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text((s['title'] ?? '').toString(),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                          color: HL.text, fontWeight: FontWeight.w800)),
                  const SizedBox(height: 3),
                  Text(
                      '${owner['name'] ?? ''} • ${s['live_viewers_total'] ?? 0} مشاهد',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style:
                          TextStyle(color: HL.textSecondary, fontSize: 12)),
                ]),
          ),
        ]),
      ),
    );
  }
}

class LiveRoomPage extends StatefulWidget {
  const LiveRoomPage(
      {super.key,
      required this.accessToken,
      required this.stream,
      required this.isHost});
  final String accessToken;
  final Map<String, dynamic> stream;
  final bool isHost;
  @override
  State<LiveRoomPage> createState() => _LiveRoomPageState();
}

class _LiveRoomPageState extends State<LiveRoomPage> {
  final _chat = TextEditingController();
  List<Map<String, dynamic>> _messages = const [];
  Map<String, dynamic> _stream = const {};
  Timer? _poll;
  Timer? _heartbeat;
  int _lastMessageId = 0;
  int _taps = 0;
  bool _muted = false;
  bool _ended = false;
  String? _engineError;

  int get _id => (_stream['id'] as num?)?.toInt() ?? 0;
  Map<String, dynamic> get _owner =>
      Map<String, dynamic>.from(_stream['owner'] as Map? ?? const {});
  Map<String, String> get _headers => {
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json',
      };

  @override
  void initState() {
    super.initState();
    _stream = widget.stream;
    _taps = (_stream['taps_total'] as num?)?.toInt() ?? 0;
    _enter();
  }

  @override
  void dispose() {
    _poll?.cancel();
    _heartbeat?.cancel();
    AgoraLiveBridge.leave();
    _chat.dispose();
    super.dispose();
  }

  Future<Map<String, dynamic>?> _post(String path,
      [Map<String, dynamic>? data]) async {
    final r = await http
        .post(Uri.parse('$_apiBase$path'),
            headers: _headers, body: jsonEncode(data ?? const {}))
        .timeout(const Duration(seconds: 15));
    final d = jsonDecode(r.body);
    if (d is! Map || d['ok'] != true) {
      throw Exception(
          (d is Map ? d['message'] ?? d['error'] : null)?.toString() ??
              'تعذر تنفيذ الطلب');
    }
    return d['data'] is Map
        ? Map<String, dynamic>.from(d['data'] as Map)
        : null;
  }

  Future<void> _enter() async {
    try {
      final entered = await _post('/live/streams/$_id/enter');
      if (entered != null && mounted) setState(() => _stream = entered);
      final token =
          await _post('/live/streams/$_id/token', {'publish': widget.isHost});
      if (token != null) {
        await AgoraLiveBridge.join(
          appId: token['appId'].toString(),
          channel: token['channel'].toString(),
          token: token['token'].toString(),
          uid: (token['uid'] as num).toInt(),
          publish: widget.isHost,
        );
      }
    } catch (e) {
      if (mounted) {
        setState(() => _engineError =
            'هناك مشكلة في خدمة البث. يمكنك التصفح وإرسال الهدايا، لكن الصوت/الفيديو غير متاح — يرجى التواصل مع الدعم الفني.');
      }
    }
    _poll = Timer.periodic(const Duration(seconds: 3), (_) => _loadMessages());
    _loadMessages();
    if (widget.isHost) {
      _heartbeat = Timer.periodic(const Duration(seconds: 20), (_) {
        _post('/live/streams/$_id/heartbeat', {'broadcasting': true})
            .catchError((_) => null);
      });
    }
  }

  Future<void> _loadMessages() async {
    try {
      final r = await http
          .get(Uri.parse('$_apiBase/live/streams/$_id/messages?after=$_lastMessageId'),
              headers: _headers)
          .timeout(const Duration(seconds: 12));
      final d = jsonDecode(r.body);
      final data = d is Map ? d['data'] : null;
      if (data is! Map || !mounted) return;
      final fresh = [
        for (final e in (data['messages'] as List? ?? const []))
          Map<String, dynamic>.from(e as Map)
      ];
      final stream = data['stream'];
      setState(() {
        if (fresh.isNotEmpty) {
          _messages = [..._messages, ...fresh];
          _lastMessageId = (fresh.last['id'] as num).toInt();
        }
        if (stream is Map) {
          _stream = Map<String, dynamic>.from(stream);
          _taps = (_stream['taps_total'] as num?)?.toInt() ?? _taps;
          if (_stream['is_live'] != true && !_ended) {
            _ended = true;
            _showEnded();
          }
        }
      });
    } catch (_) {/* الاستطلاع التالي يعيد المحاولة */}
  }

  Future<void> _showEnded() async {
    await AgoraLiveBridge.leave();
    if (!mounted) return;
    await showDialog<void>(
      context: context,
      builder: (ctx) => Directionality(
        textDirection: TextDirection.rtl,
        child: AlertDialog(
          title: const Text('انتهى البث المباشر'),
          actions: [
            FilledButton(
                onPressed: () => Navigator.of(ctx).pop(),
                child: const Text('خروج')),
          ],
        ),
      ),
    );
    if (mounted) Navigator.of(context).pop();
  }

  Future<void> _sendChat() async {
    final text = _chat.text.trim();
    if (text.isEmpty) return;
    final refusal = await WordFilter.refusal(text, 'message');
    if (refusal != null) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(refusal)));
      }
      return;
    }
    _chat.clear();
    try {
      await _post('/live/streams/$_id/messages', {'text': text});
      _loadMessages();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(e.toString().replaceFirst('Exception: ', ''))));
      }
    }
  }

  Future<void> _tapHeart() async {
    setState(() => _taps++);
    try {
      final d = await _post('/live/streams/taps', {'stream_id': _id, 'count': 1});
      if (d != null && mounted) {
        setState(() => _taps = (d['taps_total'] as num?)?.toInt() ?? _taps);
      }
    } catch (_) {/* القلب التالي يعيد المزامنة */}
  }

  Future<void> _openGifts() async {
    var balance = 0;
    try {
      final r = await http
          .get(Uri.parse('$_apiBase/wallet'), headers: _headers)
          .timeout(const Duration(seconds: 12));
      final d = jsonDecode(r.body);
      if (d is Map) balance = (d['balance'] as num?)?.toInt() ?? 0;
    } catch (_) {}
    if (!mounted) return;
    await showRoomGiftSheet(
      context,
      balance: balance,
      avatarUrl: '',
      recipients: [
        {
          'userId': _owner['id'].toString(),
          'name': (_owner['name'] ?? '').toString(),
          'avatarUrl': (_owner['avatar'] ?? '').toString(),
        }
      ],
      initialRecipientId: _owner['id'].toString(),
      loadGifts: (category) async {
        final type = switch (category) {
          'most_used' => 'most_used',
          'bag' => 'bag',
          _ => category,
        };
        final r = await http
            .get(Uri.parse('$_apiBase/gifts/v2?type=$type'), headers: _headers)
            .timeout(const Duration(seconds: 12));
        final d = jsonDecode(r.body);
        final list = d is Map ? d['gifts'] ?? d['data'] : null;
        return [
          for (final e in (list as List? ?? const []))
            Map<String, dynamic>.from(e as Map)
        ];
      },
      onSend: (gift, quantity, recipientId) async {
        final d = await _post('/gifts/v2/send', {
          'place': 'live',
          'place_id': _id,
          'id': gift['id'],
          'toUid': recipientId,
          'num': quantity,
          'from_bag': gift['bag'] == true,
          'idempotencyKey':
              'livegift:${DateTime.now().microsecondsSinceEpoch}:${gift['id']}',
        });
        return (d?['balance'] as num?)?.toInt() ?? balance;
      },
      onRequestCustomGift:
          (name, description, bytes, fileName, mediaType, durationMs, soundBytes,
              soundFileName) async {
        throw Exception('طلب الهدية الخاصة من داخل الغرفة الصوتية');
      },
      onRecharge: () => Navigator.of(context).push(MaterialPageRoute<void>(
          builder: (_) =>
              WalletPage(apiBase: _apiBase, accessToken: widget.accessToken))),
    );
  }

  Future<void> _endLive() async {
    final confirm = await showDialog<bool>(
      context: context,
      builder: (ctx) => Directionality(
        textDirection: TextDirection.rtl,
        child: AlertDialog(
          title: const Text('إنهاء البث المباشر'),
          content: const Text(
              'هل تريد إنهاء بثك المباشر الآن؟ سيغادر جميع المشاهدين'),
          actions: [
            TextButton(
                onPressed: () => Navigator.of(ctx).pop(false),
                child: const Text('إلغاء')),
            FilledButton(
                onPressed: () => Navigator.of(ctx).pop(true),
                child: const Text('إنهاء')),
          ],
        ),
      ),
    );
    if (confirm != true) return;
    _ended = true;
    try {
      await _post('/live/streams/end', {'stream_id': _id});
    } catch (_) {}
    await AgoraLiveBridge.leave();
    if (mounted) Navigator.of(context).pop();
  }

  Future<void> _more() async {
    await showModalBottomSheet<void>(
      context: context,
      builder: (ctx) => Directionality(
        textDirection: TextDirection.rtl,
        child: SafeArea(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            ListTile(
              leading: const Icon(Icons.share),
              title: const Text('مشاركة البث المباشر'),
              onTap: () async {
                await Clipboard.setData(
                    ClipboardData(text: 'Happy Live — بث مباشر #$_id'));
                if (ctx.mounted) Navigator.of(ctx).pop();
              },
            ),
            if (widget.isHost) ...[
              ListTile(
                leading: const Icon(Icons.admin_panel_settings),
                title: const Text('المشرفون'),
                onTap: () {
                  Navigator.of(ctx).pop();
                  _adminsSheet();
                },
              ),
              ListTile(
                leading: const Icon(Icons.block),
                title: const Text('المحظورون'),
                onTap: () {
                  Navigator.of(ctx).pop();
                  _bansSheet();
                },
              ),
              ListTile(
                leading: const Icon(Icons.cameraswitch),
                title: const Text('تبديل الكاميرا'),
                onTap: () {
                  Navigator.of(ctx).pop();
                  AgoraLiveBridge.flipCamera();
                },
              ),
              ListTile(
                leading: Icon(_muted ? Icons.mic_off : Icons.mic),
                title: Text(_muted ? 'إلغاء الكتم' : 'كتم'),
                onTap: () {
                  Navigator.of(ctx).pop();
                  setState(() => _muted = !_muted);
                  AgoraLiveBridge.setMuted(_muted);
                },
              ),
            ] else
              ListTile(
                leading: const Icon(Icons.report),
                title: const Text('إبلاغ'),
                onTap: () {
                  Navigator.of(ctx).pop();
                  _reportSheet();
                },
              ),
          ]),
        ),
      ),
    );
  }

  Future<List<Map<String, dynamic>>> _getList(String path) async {
    final r = await http
        .get(Uri.parse('$_apiBase$path'), headers: _headers)
        .timeout(const Duration(seconds: 12));
    final d = jsonDecode(r.body);
    final list = d is Map ? d['data'] : null;
    return [
      for (final e in (list as List? ?? const []))
        Map<String, dynamic>.from(e as Map)
    ];
  }

  Future<void> _adminsSheet() async {
    final admins = await _getList('/live/streams/$_id/admins');
    if (!mounted) return;
    await showModalBottomSheet<void>(
      context: context,
      builder: (ctx) => Directionality(
        textDirection: TextDirection.rtl,
        child: SafeArea(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            const Padding(
                padding: EdgeInsets.all(16),
                child: Text('المشرفون',
                    style:
                        TextStyle(fontSize: 17, fontWeight: FontWeight.w900))),
            if (admins.isEmpty)
              const Padding(
                  padding: EdgeInsets.all(16),
                  child: Text('لا يوجد مشرفون في البث الآن !!')),
            for (final a in admins)
              ListTile(
                title: Text((a['name'] ?? '').toString()),
                trailing: TextButton(
                  child: const Text('إزالة مشرف'),
                  onPressed: () async {
                    await http.delete(
                        Uri.parse(
                            '$_apiBase/live/streams/$_id/admins/${a['user_id']}'),
                        headers: _headers);
                    if (ctx.mounted) Navigator.of(ctx).pop();
                  },
                ),
              ),
          ]),
        ),
      ),
    );
  }

  Future<void> _bansSheet() async {
    final bans = await _getList('/live/streams/$_id/bans');
    if (!mounted) return;
    await showModalBottomSheet<void>(
      context: context,
      builder: (ctx) => Directionality(
        textDirection: TextDirection.rtl,
        child: SafeArea(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            const Padding(
                padding: EdgeInsets.all(16),
                child: Text('المحظورون',
                    style:
                        TextStyle(fontSize: 17, fontWeight: FontWeight.w900))),
            if (bans.isEmpty)
              const Padding(
                  padding: EdgeInsets.all(16),
                  child: Text('لا أحد محظور من هذا البث')),
            for (final b in bans)
              ListTile(
                title: Text((b['name'] ?? '').toString()),
                trailing: TextButton(
                  child: const Text('فك الحظر'),
                  onPressed: () async {
                    await http.delete(
                        Uri.parse(
                            '$_apiBase/live/streams/$_id/bans/${b['user_id']}'),
                        headers: _headers);
                    if (ctx.mounted) Navigator.of(ctx).pop();
                  },
                ),
              ),
          ]),
        ),
      ),
    );
  }

  Future<void> _reportSheet() async {
    final details = TextEditingController();
    var type = 'other';
    final send = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => Directionality(
        textDirection: TextDirection.rtl,
        child: StatefulBuilder(
          builder: (ctx, setSheet) => Padding(
            padding: EdgeInsets.fromLTRB(
                20, 20, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              const Text('إبلاغ',
                  style: TextStyle(fontSize: 17, fontWeight: FontWeight.w900)),
              for (final (value, label) in const [
                ('functional_problem', 'مشكلة وظيفية'),
                ('suggestion', 'اقتراح'),
                ('recharge', 'شحن'),
                ('other', 'أخرى'),
              ])
                RadioListTile<String>(
                  value: value,
                  groupValue: type,
                  title: Text(label),
                  onChanged: (v) => setSheet(() => type = v ?? 'other'),
                ),
              TextField(
                  controller: details,
                  maxLines: 3,
                  decoration: const InputDecoration(
                      labelText: 'وصف البلاغ',
                      hintText: 'يرجى إدخال جميع التفاصيل')),
              const SizedBox(height: 10),
              FilledButton(
                  onPressed: () => Navigator.of(ctx).pop(true),
                  child: const Text('إرسال')),
            ]),
          ),
        ),
      ),
    );
    if (send != true) return;
    try {
      await _post('/live/reports', {
        'user_id': _owner['id'],
        'stream_id': _id,
        'type': type,
        'details': details.text,
      });
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(const SnackBar(content: Text('تم إرسال البلاغ')));
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(e.toString().replaceFirst('Exception: ', ''))));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: Colors.black,
        body: Stack(children: [
          // الفيديو يُرسم في طبقة المتصفح خلف الواجهة (Agora web).
          const Positioned.fill(child: ColoredBox(color: Colors.black)),
          SafeArea(
            child: Column(children: [
              Padding(
                padding: const EdgeInsets.all(12),
                child: Row(children: [
                  CircleAvatar(
                    backgroundImage: (_owner['avatar'] ?? '')
                            .toString()
                            .isEmpty
                        ? null
                        : NetworkImage(_owner['avatar'].toString()),
                    child: (_owner['avatar'] ?? '').toString().isEmpty
                        ? const Icon(Icons.person)
                        : null,
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text((_owner['name'] ?? '').toString(),
                              style: const TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.w900)),
                          Text(
                              '${_stream['title'] ?? ''} • ${_stream['live_viewers_total'] ?? 0} مشاهد • ❤ $_taps',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                  color: Colors.white70, fontSize: 12)),
                        ]),
                  ),
                  IconButton(
                      onPressed: _more,
                      icon: const Icon(Icons.more_horiz, color: Colors.white)),
                  IconButton(
                    onPressed: widget.isHost
                        ? _endLive
                        : () async {
                            await AgoraLiveBridge.leave();
                            if (mounted) Navigator.of(context).pop();
                          },
                    icon: Image.asset('assets/live/exit_room_icon.png',
                        width: 26, height: 26),
                  ),
                ]),
              ),
              if (_engineError != null)
                Container(
                  margin: const EdgeInsets.symmetric(horizontal: 12),
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                      color: Colors.black54,
                      borderRadius: BorderRadius.circular(12)),
                  child: Text(_engineError!,
                      style: const TextStyle(color: Colors.white)),
                ),
              const Spacer(),
              SizedBox(
                height: 220,
                child: ListView.builder(
                  padding: const EdgeInsets.symmetric(horizontal: 12),
                  itemCount: _messages.length,
                  itemBuilder: (_, i) {
                    final m = _messages[i];
                    return Padding(
                      padding: const EdgeInsets.only(bottom: 6),
                      child: Align(
                        alignment: AlignmentDirectional.centerStart,
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                              horizontal: 10, vertical: 6),
                          decoration: BoxDecoration(
                              color: Colors.black45,
                              borderRadius: BorderRadius.circular(14)),
                          child: Text('${m['name'] ?? ''}: ${m['text'] ?? ''}',
                              style: const TextStyle(color: Colors.white)),
                        ),
                      ),
                    );
                  },
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
                child: Row(children: [
                  Expanded(
                    child: TextField(
                      controller: _chat,
                      style: const TextStyle(color: Colors.white),
                      decoration: InputDecoration(
                        hintText: 'قل شيئًا...',
                        hintStyle: const TextStyle(color: Colors.white60),
                        filled: true,
                        fillColor: Colors.black45,
                        border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(24),
                            borderSide: BorderSide.none),
                        prefixIcon: Image.asset('assets/live/chat_icon.webp',
                            width: 22, height: 22),
                      ),
                      onSubmitted: (_) => _sendChat(),
                    ),
                  ),
                  IconButton(
                      onPressed: _sendChat,
                      icon: const Icon(Icons.send, color: Colors.white)),
                  IconButton(
                      onPressed: _tapHeart,
                      icon: const Icon(Icons.favorite, color: Colors.red)),
                  GestureDetector(
                    onTap: _openGifts,
                    child: Image.asset('assets/gifts/gifts_192.webp',
                        width: 40, height: 40),
                  ),
                ]),
              ),
            ]),
          ),
        ]),
      ),
    );
  }
}
