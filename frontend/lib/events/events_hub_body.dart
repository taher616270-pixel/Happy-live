import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';

/// Events 1.4.27 tab (الفعاليات, order 40 after rooms and live):
/// cards grouped جارية الآن / قادمة / انتهت مؤخرًا with countdown
/// (تنتهي خلال / تبدأ بعد / انتهت قبل), empty state
/// «لا توجد فعاليات حاليًا — ستظهر الفعاليات هنا عندما تبدأ.»
/// A card opens the event page address from Event Rules.
class EventsHubBody extends StatefulWidget {
  const EventsHubBody({super.key, required this.accessToken});
  final String accessToken;
  @override
  State<EventsHubBody> createState() => _EventsHubBodyState();
}

class _EventsHubBodyState extends State<EventsHubBody> {
  List<Map<String, dynamic>> _items = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() { _loading = true; _error = null; });
    try {
      const base = String.fromEnvironment('HAPPY_LIVE_API_BASE',
          defaultValue:
              'https://happy-live-api.taher616270.workers.dev/api/v1');
      final res = await http.get(Uri.parse('$base/events'), headers: {
        'Authorization': 'Bearer ${widget.accessToken}',
      }).timeout(const Duration(seconds: 15));
      final decoded = jsonDecode(res.body);
      if (res.statusCode != 200 || decoded is! Map) {
        throw Exception('تعذّر تحميل الفعاليات');
      }
      final items = (decoded['items'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (!mounted) return;
      setState(() { _items = items; _loading = false; });
    } catch (e) {
      if (!mounted) return;
      setState(() { _loading = false; _error = 'تعذّر تحميل الفعاليات'; });
    }
  }

  String _countdown(Map<String, dynamic> e) {
    final now = DateTime.now();
    final starts = DateTime.tryParse('${e['starts_at']}') ?? now;
    final ends = DateTime.tryParse('${e['ends_at']}') ?? now;
    final state = '${e['state']}';
    final diff = state == 'live'
        ? ends.difference(now)
        : state == 'upcoming'
            ? starts.difference(now)
            : now.difference(ends);
    String unit(int v, String one, String two, String few, String many) =>
        v == 1 ? one : v == 2 ? two : v <= 10 ? '$v $few' : '$v $many';
    String time;
    if (diff.inDays >= 1) {
      time = unit(diff.inDays, 'يوم', 'يومان', 'أيام', 'يومًا');
      if (diff.inHours % 24 > 0) {
        time = '$time و${unit(diff.inHours % 24, 'ساعة', 'ساعتان', 'ساعات', 'ساعة')}';
      }
    } else if (diff.inHours >= 1) {
      time = unit(diff.inHours, 'ساعة', 'ساعتان', 'ساعات', 'ساعة');
    } else if (diff.inMinutes >= 1) {
      time = unit(diff.inMinutes, 'دقيقة', 'دقيقتان', 'دقائق', 'دقيقة');
    } else {
      return 'أقل من دقيقة';
    }
    return state == 'live'
        ? 'تنتهي خلال $time'
        : state == 'upcoming'
            ? 'تبدأ بعد $time'
            : 'انتهت قبل $time';
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) {
      return Center(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(_error!, style: TextStyle(color: HL.text)),
          const SizedBox(height: 12),
          OutlinedButton(onPressed: _load, child: const Text('حاول مرة أخرى')),
        ]),
      );
    }
    if (_items.isEmpty) {
      return RefreshIndicator(
        onRefresh: _load,
        child: ListView(children: [
          const SizedBox(height: 80),
          Icon(Icons.celebration_rounded, size: 56, color: HL.textSecondary),
          const SizedBox(height: 14),
          Text('لا توجد فعاليات حاليًا',
              textAlign: TextAlign.center,
              style: TextStyle(
                  color: HL.text, fontSize: 17, fontWeight: FontWeight.w800)),
          const SizedBox(height: 6),
          Text('ستظهر الفعاليات هنا عندما تبدأ.',
              textAlign: TextAlign.center,
              style: TextStyle(color: HL.textSecondary)),
        ]),
      );
    }
    const sections = [
      ('live', 'جارية الآن', 'جارية'),
      ('upcoming', 'قادمة', 'قادمة'),
      ('ended', 'انتهت مؤخرًا', 'انتهت'),
    ];
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          for (final (state, title, chip) in sections)
            if (_items.any((e) => e['state'] == state)) ...[
              Padding(
                padding: const EdgeInsets.only(top: 16, bottom: 8),
                child: Text(title,
                    style: TextStyle(
                        color: HL.textSecondary, fontWeight: FontWeight.w700)),
              ),
              for (final e in _items.where((e) => e['state'] == state))
                Card(
                  color: HL.card,
                  child: ListTile(
                    leading: Icon(Icons.celebration_rounded, color: HL.primary),
                    title: Text('${e['title']}',
                        style: TextStyle(
                            color: HL.text, fontWeight: FontWeight.w800)),
                    subtitle: Text(
                        '${e['subtitle'] ?? ''}\n${_countdown(e)}'.trim(),
                        style: TextStyle(color: HL.textSecondary)),
                    trailing: Chip(label: Text(chip)),
                    onTap: () {
                      final url = '${e['url'] ?? ''}';
                      if (url.isNotEmpty) {
                        Navigator.of(context).push(MaterialPageRoute(
                          builder: (_) => _EventPage(
                              title: '${e['title']}', url: url),
                        ));
                      }
                    },
                  ),
                ),
            ],
        ],
      ),
    );
  }
}

class _EventPage extends StatelessWidget {
  const _EventPage({required this.title, required this.url});
  final String title;
  final String url;
  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: SelectableText(url,
              textAlign: TextAlign.center,
              style: TextStyle(color: HL.primary)),
        ),
      ),
    );
  }
}
