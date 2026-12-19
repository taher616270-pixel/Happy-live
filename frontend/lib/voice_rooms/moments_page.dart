import 'dart:convert';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';
import '../word_filter/word_filter.dart';

/// اللحظات (moments 1.4.25) بشكل الحزمة: تابات الكل/الأحدث/المتابَعون،
/// بحث، نشر لحظة بنص وصور، إعجاب وتعليق ومشاهدة ومشاركة وهدية وبلاغ
/// وحذف، وتفاصيل اللحظة (تعليقات/إعجابات) وترتيب الهدايا. الأيقونات
/// والنصوص من ملفات الحزمة كما أُرسلت، وكل زر مربوط بعقد Worker.
class MomentsPage extends StatefulWidget {
  const MomentsPage({
    super.key,
    required this.accessToken,
    this.userId,
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
  });

  final String accessToken;
  // When set, only this user's moments (profile «لحظات» tab).
  final String? userId;
  final String apiBase;

  @override
  State<MomentsPage> createState() => _MomentsPageState();
}

class _MomentsPageState extends State<MomentsPage> {
  bool _loading = true;
  String? _error;
  String _tab = 'all';
  List<Map<String, dynamic>> _moments = const [];
  final TextEditingController _composer = TextEditingController();
  final TextEditingController _search = TextEditingController();
  final List<Uint8List> _pickedImages = [];
  bool _publishing = false;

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
    _composer.dispose();
    _search.dispose();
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

  void _toast(Object error) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
        content:
            Text(error.toString().replaceFirst('Exception: ', ''))));
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final query = _search.text.trim();
      final path = query.isNotEmpty
          ? '/moments/search?q=${Uri.encodeQueryComponent(query)}'
          : widget.userId != null
              ? '/moment?type=user&user_id=${Uri.encodeQueryComponent(widget.userId!)}'
              : '/moments/feed?type=$_tab';
      final data = await _request('GET', path);
      if (!mounted) return;
      setState(() {
        _moments = data['moments'] is List
            ? (data['moments'] as List)
                .whereType<Map>()
                .map((e) => Map<String, dynamic>.from(e))
                .toList()
            : const [];
        _loading = false;
      });
      for (final moment in _moments.take(10)) {
        _request('POST', '/moment/${moment['id']}/view')
            .catchError((_) => <String, dynamic>{});
      }
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<String> _uploadImage(Uint8List bytes) async {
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
          'happy-live-moment-${DateTime.now().millisecondsSinceEpoch}.jpg',
      'useUniqueFileName': 'true',
      'folder': '/happy-live/moments',
    });
    request.files.add(
        http.MultipartFile.fromBytes('file', bytes, filename: 'moment.jpg'));
    final streamed = await request.send().timeout(const Duration(seconds: 60));
    final response = await http.Response.fromStream(streamed);
    final data = jsonDecode(response.body);
    if (response.statusCode < 200 ||
        response.statusCode >= 300 ||
        data is! Map ||
        data['url'] is! String) {
      throw Exception('تعذر رفع الصورة إلى مساحة التخزين');
    }
    return data['url'] as String;
  }

  Future<void> _pickImages() async {
    try {
      final picked = await ImagePicker()
          .pickMultiImage(imageQuality: 85, limit: 10);
      for (final file in picked) {
        _pickedImages.add(await file.readAsBytes());
      }
      if (mounted) setState(() {});
    } catch (_) {
      _toast('تعذر فتح الصور');
    }
  }

  Future<void> _publish() async {
    final content = _composer.text.trim();
    if ((content.isEmpty && _pickedImages.isEmpty) || _publishing) return;
    await WordFilter.ensureLoaded();
    final banned = WordFilter.find(content);
    if (banned != null) {
      _toast('لم تُنشر لحظتك: كلمة «$banned» غير مسموح بها.');
      return;
    }
    setState(() => _publishing = true);
    try {
      final images = <String>[];
      for (final bytes in _pickedImages) {
        images.add(await _uploadImage(bytes));
      }
      await _request('POST', '/moment', {
        'content': content,
        'images': images,
      });
      _composer.clear();
      _pickedImages.clear();
      await _load();
    } catch (error) {
      _toast(error);
    } finally {
      if (mounted) setState(() => _publishing = false);
    }
  }

  Future<void> _like(Map<String, dynamic> moment) async {
    try {
      final data = await _request('POST', '/moment/${moment['id']}/like');
      if (!mounted) return;
      setState(() {
        moment['liked'] = data['liked'] == true;
        moment['likes'] = data['likes'] ?? moment['likes'];
      });
    } catch (error) {
      _toast(error);
    }
  }

  Future<void> _share(Map<String, dynamic> moment) async {
    try {
      final data = await _request('POST', '/moment/${moment['id']}/share');
      await Clipboard.setData(
          ClipboardData(text: 'لحظة في Happy Live: ${moment['content'] ?? ''}'));
      if (!mounted) return;
      setState(() => moment['shares'] = data['shares'] ?? moment['shares']);
      _toast('تم نسخ اللحظة للمشاركة');
    } catch (error) {
      _toast(error);
    }
  }

  Future<void> _follow(Map<String, dynamic> moment) async {
    try {
      await _request('POST', '/users/${moment['userId']}/follow');
      if (!mounted) return;
      setState(() => moment['followed'] = moment['followed'] != true);
    } catch (error) {
      _toast(error);
    }
  }

  Future<void> _delete(Map<String, dynamic> moment) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('حذف اللحظة'),
        content: const Text('جارٍ الحذف... هل أنت متأكد؟'),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('إلغاء')),
          TextButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('حذف')),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await _request('DELETE', '/moment/${moment['id']}');
      await _load();
    } catch (error) {
      _toast(error);
    }
  }

  Future<void> _report(Map<String, dynamic> moment) async {
    final details = TextEditingController();
    String type = 'التنمر';
    final sent = await showDialog<bool>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('إبلاغ'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text('اشرح مشكلتك'),
              const SizedBox(height: 8),
              Wrap(
                spacing: 8,
                children: [
                  for (final reason in const [
                    'التنمر',
                    'إباحية',
                    'إزعاج',
                    'أخرى'
                  ])
                    ChoiceChip(
                      label: Text(reason),
                      selected: type == reason,
                      onSelected: (_) => setDialogState(() => type = reason),
                    ),
                ],
              ),
              const SizedBox(height: 8),
              TextField(
                controller: details,
                decoration: const InputDecoration(hintText: 'تفاصيل'),
                maxLines: 3,
              ),
            ],
          ),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(context, false),
                child: const Text('إلغاء')),
            TextButton(
                onPressed: () => Navigator.pop(context, true),
                child: const Text('إبلاغ')),
          ],
        ),
      ),
    );
    if (sent != true) return;
    try {
      await _request('POST', '/moment/${moment['id']}/report',
          {'type': type, 'description': details.text.trim()});
      _toast('تم إرسال الإبلاغ');
    } catch (error) {
      _toast(error);
    }
  }

  Future<void> _gift(Map<String, dynamic> moment) async {
    try {
      final data = await _request('GET', '/gifts/v2');
      final gifts = data['data'] is Map && (data['data'] as Map)['gifts'] is List
          ? ((data['data'] as Map)['gifts'] as List)
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList()
          : data['gifts'] is List
              ? (data['gifts'] as List)
                  .whereType<Map>()
                  .map((e) => Map<String, dynamic>.from(e))
                  .toList()
              : const <Map<String, dynamic>>[];
      if (!mounted) return;
      await showModalBottomSheet<void>(
        context: context,
        builder: (context) => Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text('هدية',
                  style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              const SizedBox(height: 12),
              if (gifts.isEmpty)
                const Text('لا توجد هدايا متاحة')
              else
                ConstrainedBox(
                  constraints: const BoxConstraints(maxHeight: 320),
                  child: GridView.builder(
                    shrinkWrap: true,
                    gridDelegate:
                        const SliverGridDelegateWithFixedCrossAxisCount(
                            crossAxisCount: 4, childAspectRatio: 0.8),
                    itemCount: gifts.length,
                    itemBuilder: (context, index) {
                      final gift = gifts[index];
                      return InkWell(
                        onTap: () async {
                          Navigator.pop(context);
                          try {
                            final result = await _request(
                                'POST', '/moment/${moment['id']}/gift', {
                              'gift_id': gift['id'],
                              'num': 1,
                              'idempotencyKey':
                                  '${moment['id']}-${gift['id']}-${DateTime.now().microsecondsSinceEpoch}',
                            });
                            _toast(result['message'] ?? 'تم إرسال الهدية');
                            await _load();
                          } catch (error) {
                            _toast(error);
                          }
                        },
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Image.asset('assets/moments/gift_box.webp',
                                width: 36, height: 36),
                            Text('${gift['name'] ?? ''}',
                                maxLines: 1, overflow: TextOverflow.ellipsis),
                            Text('${gift['price'] ?? gift['coin_price'] ?? 0}'),
                          ],
                        ),
                      );
                    },
                  ),
                ),
            ],
          ),
        ),
      );
    } catch (error) {
      _toast(error);
    }
  }

  Future<void> _giftRank(Map<String, dynamic> moment) async {
    try {
      final data =
          await _request('GET', '/moments/users/${moment['userId']}/gifts');
      final gifts = data['gifts'] is List
          ? (data['gifts'] as List)
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList()
          : const <Map<String, dynamic>>[];
      if (!mounted) return;
      await showModalBottomSheet<void>(
        context: context,
        builder: (context) => Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text('ترتيب الهدايا',
                  style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              const SizedBox(height: 12),
              if (gifts.isEmpty)
                const Text('أرسل هدية لتظهر في القائمة')
              else
                for (final gift in gifts)
                  ListTile(
                    leading: Image.asset(
                        'assets/moments/gifter_placeholder.png',
                        width: 36,
                        height: 36),
                    title: Text('${gift['name'] ?? '—'}'),
                    trailing: Text('${gift['total'] ?? 0}'),
                  ),
            ],
          ),
        ),
      );
    } catch (error) {
      _toast(error);
    }
  }

  Future<void> _details(Map<String, dynamic> moment) async {
    final controller = TextEditingController();
    var showLikes = false;
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (context) => StatefulBuilder(
        builder: (context, setSheetState) {
          return Padding(
            padding: EdgeInsets.fromLTRB(
                20, 20, 20, 20 + MediaQuery.of(context).viewInsets.bottom),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text('تفاصيل اللحظة',
                    style:
                        TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                const SizedBox(height: 12),
                Row(
                  children: [
                    ChoiceChip(
                      label: const Text('التعليقات'),
                      selected: !showLikes,
                      onSelected: (_) =>
                          setSheetState(() => showLikes = false),
                    ),
                    const SizedBox(width: 8),
                    ChoiceChip(
                      label: const Text('الإعجابات'),
                      selected: showLikes,
                      onSelected: (_) =>
                          setSheetState(() => showLikes = true),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                FutureBuilder<Map<String, dynamic>>(
                  future: _request(
                      'GET',
                      showLikes
                          ? '/moment/${moment['id']}/like'
                          : '/moment/${moment['id']}/comment'),
                  builder: (context, snapshot) {
                    final key = showLikes ? 'likes' : 'comments';
                    final items = snapshot.data?[key] is List
                        ? (snapshot.data![key] as List)
                            .whereType<Map>()
                            .map((e) => Map<String, dynamic>.from(e))
                            .toList()
                        : const <Map<String, dynamic>>[];
                    if (snapshot.connectionState == ConnectionState.waiting) {
                      return const Center(child: CircularProgressIndicator());
                    }
                    if (items.isEmpty) {
                      return Text(showLikes
                          ? 'لا توجد إعجابات بعد'
                          : 'لا توجد تعليقات بعد. كن أول من يعلّق');
                    }
                    return ConstrainedBox(
                      constraints: const BoxConstraints(maxHeight: 320),
                      child: ListView(
                        shrinkWrap: true,
                        children: [
                          for (final item in items)
                            ListTile(
                              title: Text(
                                  '${item['authorName'] ?? item['name'] ?? '—'}'),
                              subtitle: showLikes
                                  ? const Text('أعجبه')
                                  : Text('${item['content'] ?? ''}'),
                              trailing: !showLikes &&
                                      (moment['isMine'] == true)
                                  ? IconButton(
                                      icon: Image.asset(
                                          'assets/moments/trash_icon.png',
                                          width: 20,
                                          height: 20),
                                      onPressed: () async {
                                        await _request('DELETE',
                                            '/moment/${moment['id']}/comment/${item['id']}');
                                        setSheetState(() {});
                                        await _load();
                                      },
                                    )
                                  : null,
                            ),
                        ],
                      ),
                    );
                  },
                ),
                if (!showLikes) ...[
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: controller,
                          decoration: const InputDecoration(
                              hintText: 'اكتب تعليقًا'),
                        ),
                      ),
                      IconButton(
                        icon: Image.asset('assets/moments/send_icon.png',
                            width: 24, height: 24),
                        onPressed: () async {
                          final content = controller.text.trim();
                          if (content.isEmpty) return;
                          await WordFilter.ensureLoaded();
    final banned = WordFilter.find(content);
                          if (banned != null) {
                            _toast(
                                'لم يُنشر تعليقك: كلمة «$banned» غير مسموح بها.');
                            return;
                          }
                          try {
                            await _request(
                                'POST', '/moment/${moment['id']}/comment',
                                {'content': content});
                            controller.clear();
                            setSheetState(() {});
                            await _load();
                          } catch (error) {
                            _toast(error);
                          }
                        },
                      ),
                    ],
                  ),
                ],
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _action(String asset, String label, VoidCallback onTap) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Image.asset(asset, width: 22, height: 22),
            const SizedBox(width: 4),
            Text(label, style: TextStyle(color: HL.textSecondary)),
          ],
        ),
      ),
    );
  }

  Widget _card(Map<String, dynamic> moment) {
    final images = moment['images'] is List
        ? (moment['images'] as List).map((e) => e.toString()).toList()
        : const <String>[];
    final liked = moment['liked'] == true || moment['liked'] == 1;
    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: HL.card,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: HL.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              CircleAvatar(
                backgroundColor: HL.primary.withValues(alpha: 0.15),
                child: Text(
                    '${moment['authorName'] ?? '؟'}'.characters.first),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('${moment['authorName'] ?? '—'}',
                        style: TextStyle(
                            color: HL.text, fontWeight: FontWeight.w800)),
                    Text('${moment['createdAt'] ?? ''}',
                        style: TextStyle(
                            color: HL.textSecondary, fontSize: 11)),
                  ],
                ),
              ),
              if (moment['isMine'] != true)
                TextButton(
                  onPressed: () => _follow(moment),
                  child: Text(moment['followed'] == true ? 'متابَع' : 'متابعة'),
                ),
              PopupMenuButton<String>(
                onSelected: (value) {
                  if (value == 'delete') _delete(moment);
                  if (value == 'report') _report(moment);
                  if (value == 'giftRank') _giftRank(moment);
                },
                itemBuilder: (context) => [
                  const PopupMenuItem(
                      value: 'giftRank', child: Text('ترتيب الهدايا')),
                  if (moment['isMine'] == true)
                    const PopupMenuItem(value: 'delete', child: Text('حذف'))
                  else
                    const PopupMenuItem(value: 'report', child: Text('إبلاغ')),
                ],
              ),
            ],
          ),
          if ('${moment['content'] ?? ''}'.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('${moment['content']}',
                style: TextStyle(color: HL.text, fontSize: 15)),
          ],
          if (images.isNotEmpty) ...[
            const SizedBox(height: 10),
            SizedBox(
              height: 220,
              child: PageView(
                children: [
                  for (final image in images)
                    ClipRRect(
                      borderRadius: BorderRadius.circular(14),
                      child: HappyNetworkImage(image, fit: BoxFit.cover),
                    ),
                ],
              ),
            ),
          ],
          const SizedBox(height: 8),
          Wrap(
            children: [
              _action(
                  liked
                      ? 'assets/moments/love_heart_icon2.png'
                      : 'assets/moments/love_heart_icon.png',
                  '${moment['likes'] ?? 0}',
                  () => _like(moment)),
              _action('assets/moments/comment_icon.png',
                  '${moment['comments'] ?? 0}', () => _details(moment)),
              _action('assets/moments/gift_box.webp',
                  '${moment['giftValue'] ?? 0}', () => _gift(moment)),
              _action('assets/moments/share_moment.png',
                  '${moment['shares'] ?? 0}', () => _share(moment)),
            ],
          ),
        ],
      ),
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
              Image.asset('assets/moments/moment.webp',
                  width: 24, height: 24),
              const SizedBox(width: 8),
              const Text('لحظة',
                  style: TextStyle(fontWeight: FontWeight.w900)),
            ],
          ),
        ),
        body: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 30),
            children: [
              if (widget.userId == null) ...[
                Row(
                  children: [
                    for (final tab in const [
                      ['all', 'الكل'],
                      ['latest', 'الأحدث'],
                      ['following', 'المتابَعون'],
                    ])
                      Padding(
                        padding: const EdgeInsets.only(left: 8),
                        child: ChoiceChip(
                          label: Text(tab[1]),
                          selected: _tab == tab[0],
                          onSelected: (_) {
                            setState(() => _tab = tab[0]);
                            _load();
                          },
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: _search,
                  decoration: InputDecoration(
                    hintText: 'بحث',
                    prefixIcon: const Icon(Icons.search_rounded),
                    suffixIcon: IconButton(
                      icon: const Icon(Icons.arrow_forward_rounded),
                      onPressed: _load,
                    ),
                  ),
                  onSubmitted: (_) => _load(),
                ),
                const SizedBox(height: 12),
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: HL.card,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: HL.border),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const Text('نشر لحظة',
                          style: TextStyle(fontWeight: FontWeight.w800)),
                      TextField(
                        controller: _composer,
                        maxLines: 3,
                        decoration: const InputDecoration(
                            hintText: 'شارك لحظتك', border: InputBorder.none),
                      ),
                      if (_pickedImages.isNotEmpty)
                        SizedBox(
                          height: 80,
                          child: ListView(
                            scrollDirection: Axis.horizontal,
                            children: [
                              for (final bytes in _pickedImages)
                                Padding(
                                  padding: const EdgeInsets.only(left: 8),
                                  child: ClipRRect(
                                    borderRadius: BorderRadius.circular(10),
                                    child: Image.memory(bytes,
                                        width: 80, height: 80, fit: BoxFit.cover),
                                  ),
                                ),
                            ],
                          ),
                        ),
                      Row(
                        children: [
                          TextButton.icon(
                            onPressed: _pickImages,
                            icon: Image.asset('assets/moments/add_images.png',
                                width: 22, height: 22),
                            label: const Text('إضافة صورة'),
                          ),
                          const Spacer(),
                          ElevatedButton(
                            onPressed: _publishing ? null : _publish,
                            child: Text(_publishing ? 'جارٍ النشر...' : 'نشر'),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 14),
              ],
              if (_loading)
                const Padding(
                  padding: EdgeInsets.all(30),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (_error != null)
                Column(
                  children: [
                    Text(_error!, textAlign: TextAlign.center),
                    TextButton(
                        onPressed: _load, child: const Text('إعادة المحاولة')),
                  ],
                )
              else if (_moments.isEmpty)
                Column(
                  children: [
                    Image.asset('assets/moments/empty_state_art.png',
                        width: 140, height: 140),
                    const SizedBox(height: 10),
                    const Text('لا يوجد لحظات الآن. حاول مرة أخرى!'),
                  ],
                )
              else
                for (final moment in _moments) _card(moment),
            ],
          ),
        ),
      ),
    );
  }
}
