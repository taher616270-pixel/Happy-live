import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';

/// اللحظات (Moments) بشكلها في App Go: بطاقة المنشور (الصورة والاسم
/// والوقت في الأعلى، النص، ثم صف الإجراءات: إعجاب وتعليق)، وحقل
/// «شارك لحظتك». البيانات من عقد Worker للّحظات (moments) على جداول
/// المنشورات نفسها — كل زر يعمل، ولا بيانات وهمية.
class MomentsPage extends StatefulWidget {
  const MomentsPage({
    super.key,
    required this.accessToken,
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
  });

  final String accessToken;
  final String apiBase;

  @override
  State<MomentsPage> createState() => _MomentsPageState();
}

class _MomentsPageState extends State<MomentsPage> {
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _moments = const [];
  final TextEditingController _composer = TextEditingController();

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
    super.dispose();
  }

  Future<Map<String, dynamic>> _request(
      String method, String path, [Map<String, dynamic>? body]) async {
    final uri = Uri.parse('${widget.apiBase}$path');
    final response = method == 'GET'
        ? await http.get(uri, headers: _headers).timeout(
              const Duration(seconds: 15))
        : method == 'DELETE'
            ? await http.delete(uri, headers: _headers).timeout(
                  const Duration(seconds: 15))
            : await http
                .post(uri, headers: _headers, body: jsonEncode(body ?? {}))
                .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(response.body);
    if ((response.statusCode != 200 && response.statusCode != 201) ||
        decoded is! Map ||
        decoded['ok'] != true) {
      throw Exception(decoded is Map
          ? (decoded['message'] ?? decoded['error'] ?? 'تعذر تنفيذ الطلب').toString()
          : 'تعذر تنفيذ الطلب');
    }
    return Map<String, dynamic>.from(decoded);
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await _request('GET', '/moments');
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
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _publish() async {
    final content = _composer.text.trim();
    if (content.isEmpty) return;
    try {
      await _request('POST', '/moments', {'content': content});
      _composer.clear();
      await _load();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(error.toString().replaceFirst('Exception: ', ''))));
    }
  }

  Future<void> _like(Map<String, dynamic> moment) async {
    try {
      final data = await _request('POST', '/moments/${moment['id']}/like');
      if (!mounted) return;
      setState(() {
        moment['liked'] = data['liked'] == true ? 1 : 0;
        moment['likes'] = data['likes'] ?? moment['likes'];
      });
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(error.toString().replaceFirst('Exception: ', ''))));
    }
  }

  Future<void> _comments(Map<String, dynamic> moment) async {
    final controller = TextEditingController();
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (context) => StatefulBuilder(
        builder: (context, setSheetState) {
          return Padding(
            padding: EdgeInsets.fromLTRB(
                20, 20, 20, 20 + MediaQuery.of(context).viewInsets.bottom),
            child: FutureBuilder<Map<String, dynamic>>(
              future: _request('GET', '/moments/${moment['id']}/comments'),
              builder: (context, snapshot) {
                final comments = snapshot.data?['comments'] is List
                    ? (snapshot.data!['comments'] as List)
                        .whereType<Map>()
                        .map((e) => Map<String, dynamic>.from(e))
                        .toList()
                    : const <Map<String, dynamic>>[];
                return Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Text('تعليقات اللحظة',
                        style: TextStyle(
                            fontSize: 18, fontWeight: FontWeight.w800)),
                    const SizedBox(height: 12),
                    if (snapshot.connectionState == ConnectionState.waiting)
                      const Center(child: CircularProgressIndicator())
                    else if (comments.isEmpty)
                      const Text('لا توجد تعليقات بعد')
                    else
                      ConstrainedBox(
                        constraints: const BoxConstraints(maxHeight: 320),
                        child: ListView(
                          shrinkWrap: true,
                          children: [
                            for (final comment in comments)
                              ListTile(
                                title: Text('${comment['authorName'] ?? '—'}'),
                                subtitle: Text('${comment['content'] ?? ''}'),
                              ),
                          ],
                        ),
                      ),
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
                          icon: const Icon(Icons.send_rounded),
                          onPressed: () async {
                            final content = controller.text.trim();
                            if (content.isEmpty) return;
                            await _request(
                                'POST', '/moments/${moment['id']}/comments',
                                {'content': content});
                            controller.clear();
                            setSheetState(() {});
                            await _load();
                          },
                        ),
                      ],
                    ),
                  ],
                );
              },
            ),
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        body: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
            children: [
              const Text('اللحظات',
                  style: TextStyle(fontSize: 24, fontWeight: FontWeight.w900)),
              const SizedBox(height: 12),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: _composer,
                          maxLines: 2,
                          decoration: const InputDecoration(
                              hintText: 'شارك لحظتك…', border: InputBorder.none),
                        ),
                      ),
                      FilledButton(
                          onPressed: _publish, child: const Text('نشر')),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 16),
              if (_loading)
                const Padding(
                  padding: EdgeInsets.all(48),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (_error != null)
                Column(
                  children: [
                    Text(_error!, textAlign: TextAlign.center),
                    const SizedBox(height: 12),
                    FilledButton(
                        onPressed: _load, child: const Text('حاول مرة أخرى')),
                  ],
                )
              else if (_moments.isEmpty)
                const Padding(
                  padding: EdgeInsets.all(32),
                  child: Text('لا توجد لحظات بعد — شارك أول لحظة',
                      textAlign: TextAlign.center),
                )
              else
                for (final moment in _moments) ...[
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              CircleAvatar(
                                backgroundColor: HL.surfaceAlt,
                                child: '${moment['authorImage'] ?? ''}'
                                        .startsWith('http')
                                    ? ClipOval(
                                        child: HappyNetworkImage(
                                            '${moment['authorImage']}',
                                            width: 40,
                                            height: 40))
                                    : Icon(Icons.person_rounded,
                                        color: HL.primary),
                              ),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text('${moment['authorName'] ?? '—'}',
                                        style: const TextStyle(
                                            fontWeight: FontWeight.w800)),
                                    Text('${moment['createdAt'] ?? ''}',
                                        style: TextStyle(
                                            color: HL.textSecondary,
                                            fontSize: 12)),
                                  ],
                                ),
                              ),
                              PopupMenuButton<String>(
                                onSelected: (value) async {
                                  if (value == 'delete') {
                                    await _request(
                                        'DELETE', '/moments/${moment['id']}');
                                    await _load();
                                  }
                                },
                                itemBuilder: (context) => const [
                                  PopupMenuItem(
                                      value: 'delete', child: Text('حذف لحظتي')),
                                ],
                              ),
                            ],
                          ),
                          const SizedBox(height: 10),
                          Text('${moment['content'] ?? ''}',
                              style: const TextStyle(fontSize: 16)),
                          const SizedBox(height: 10),
                          Row(
                            children: [
                              TextButton.icon(
                                onPressed: () => _like(moment),
                                icon: Icon(
                                  moment['liked'] == 1 || moment['liked'] == true
                                      ? Icons.favorite_rounded
                                      : Icons.favorite_border_rounded,
                                  color: moment['liked'] == 1 ||
                                          moment['liked'] == true
                                      ? Colors.red
                                      : HL.textSecondary,
                                ),
                                label: Text('${moment['likes'] ?? 0}'),
                              ),
                              TextButton.icon(
                                onPressed: () => _comments(moment),
                                icon: const Icon(Icons.mode_comment_outlined),
                                label: Text('${moment['comments'] ?? 0}'),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 12),
                ],
            ],
          ),
        ),
      ),
    );
  }
}
