import 'package:flutter/material.dart';
import 'feed_icons.dart';
import 'feed_models.dart';
import 'feed_repository.dart';

class FeedSearchPage extends StatefulWidget {
  final FeedRepository repo;
  const FeedSearchPage({super.key, required this.repo});

  @override
  State<FeedSearchPage> createState() => _FeedSearchPageState();
}

class _FeedSearchPageState extends State<FeedSearchPage> {
  final TextEditingController _t = TextEditingController();
  List<FeedVideo> _res = [];
  bool _loading = false, _searched = false;
  String _selectedFilter = 'الكل';

  final List<String> _filters = ['الكل', 'فيديوهات', 'حسابات', 'بث مباشر', 'هاشتاق'];
  final List<String> _trendingTags = [
    '#HappyLive',
    '#تحدي_PK',
    '#بثوث_مباشرة',
    '#مواهب_عربية',
    '#ضحك_وفلة',
    '#أغاني_ترند',
    '#يوميات_لايف'
  ];

  final List<Map<String, dynamic>> _recommendedCreators = [
    {'name': 'سلطان لايف', 'tag': '@sultan_live', 'followers': '145K', 'live': true, 'vip': 'VIP 8'},
    {'name': 'نور الملكة', 'tag': '@nour_queen', 'followers': '92K', 'live': false, 'vip': 'VIP 6'},
    {'name': 'كابتن ماجد', 'tag': '@majed_stream', 'followers': '78K', 'live': true, 'vip': 'VIP 5'},
    {'name': 'سارة ستار', 'tag': '@sara_star', 'followers': '210K', 'live': false, 'vip': 'VIP 9'},
  ];

  final List<String> _recentSearches = [
    'تحدي اليوم',
    'أقوى دعم لايف',
    'مقاطع مضحكة',
    'شيلات حماسية'
  ];

  Future<void> _go([String? query]) async {
    final q = (query ?? _t.text).trim();
    if (q.isEmpty) return;
    if (query != null) _t.text = query;
    setState(() {
      _loading = true;
      _searched = true;
    });
    try {
      _res = await widget.repo.search(q);
    } catch (_) {
      _res = [];
    }
    if (mounted) setState(() => _loading = false);
  }

  void _clear() {
    _t.clear();
    setState(() {
      _searched = false;
      _res.clear();
    });
  }

  @override
  void dispose() {
    _t.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: const Color(0xFF090710),
        appBar: AppBar(
          backgroundColor: const Color(0xFF130E20),
          elevation: 0,
          leading: IconButton(
            icon: const Icon(Icons.arrow_back_ios_rounded, color: Colors.white, size: 20),
            onPressed: () => Navigator.pop(context),
          ),
          titleSpacing: 0,
          title: Container(
            height: 42,
            margin: const EdgeInsets.only(left: 12),
            decoration: BoxDecoration(
              color: const Color(0xFF1F1535),
              borderRadius: BorderRadius.circular(22),
              border: Border.all(color: kNeonCyan.withOpacity(0.35), width: 1.2),
              boxShadow: [
                BoxShadow(
                  color: kNeonCyan.withOpacity(0.12),
                  blurRadius: 8,
                ),
              ],
            ),
            child: TextField(
              controller: _t,
              autofocus: false,
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _go(),
              style: const TextStyle(color: Colors.white, fontSize: 14.5),
              decoration: InputDecoration(
                hintText: 'ابحث عن منشئين، فيديوهات، أو بث مباشر...',
                hintStyle: TextStyle(color: Colors.white.withOpacity(0.45), fontSize: 13.5),
                prefixIcon: const Icon(Icons.search_rounded, color: kNeonCyan, size: 22),
                suffixIcon: _t.text.isNotEmpty
                    ? IconButton(
                        icon: const Icon(Icons.close_rounded, color: Colors.white70, size: 18),
                        onPressed: _clear,
                      )
                    : null,
                contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                border: InputBorder.none,
              ),
              onChanged: (_) => setState(() {}),
            ),
          ),
          actions: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 10),
              child: GestureDetector(
                onTap: () => _go(),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    gradient: const LinearGradient(
                      colors: [kNeonFuchsia, kNeonCyan],
                    ),
                    borderRadius: BorderRadius.circular(16),
                  ),
                  child: const Text(
                    'بحث',
                    style: TextStyle(color: Colors.white, fontSize: 13.5, fontWeight: FontWeight.bold),
                  ),
                ),
              ),
            ),
          ],
        ),
        body: Column(
          children: [
            // Filter categories pills
            Container(
              height: 46,
              color: const Color(0xFF130E20),
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                itemCount: _filters.length,
                separatorBuilder: (_, __) => const SizedBox(width: 8),
                itemBuilder: (_, i) {
                  final f = _filters[i];
                  final sel = f == _selectedFilter;
                  return GestureDetector(
                    onTap: () => setState(() => _selectedFilter = f),
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 16),
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: sel ? kNeonFuchsia.withOpacity(0.2) : const Color(0xFF1E172F),
                        borderRadius: BorderRadius.circular(18),
                        border: Border.all(
                          color: sel ? kNeonFuchsia : Colors.white.withOpacity(0.1),
                          width: 1.2,
                        ),
                      ),
                      child: Text(
                        f,
                        style: TextStyle(
                          color: sel ? kNeonFuchsia : Colors.white70,
                          fontSize: 13,
                          fontWeight: sel ? FontWeight.w700 : FontWeight.w500,
                        ),
                      ),
                    ),
                  );
                },
              ),
            ),

            Expanded(
              child: _loading
                  ? const Center(
                      child: CircularProgressIndicator(color: kNeonCyan, strokeWidth: 2),
                    )
                  : _searched
                      ? _buildSearchResults()
                      : _buildDiscoveryView(),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildSearchResults() {
    if (_res.isEmpty) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.search_off_rounded, size: 70, color: Colors.white.withOpacity(0.25)),
            const SizedBox(height: 14),
            const Text(
              'لا توجد نتائج مطابقة لبحثك',
              style: TextStyle(color: Colors.white70, fontSize: 15, fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 6),
            Text(
              'جرّب البحث بكلمات أخرى أو تصفح الهاشتاقات الرائجة',
              style: TextStyle(color: Colors.white.withOpacity(0.4), fontSize: 13),
            ),
          ],
        ),
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.all(12),
      itemCount: _res.length,
      separatorBuilder: (_, __) => const Divider(color: Color(0x22FFFFFF), height: 1),
      itemBuilder: (_, i) {
        final item = _res[i];
        return ListTile(
          contentPadding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
          leading: Stack(
            children: [
              CircleAvatar(
                radius: 24,
                backgroundColor: const Color(0xFF24183E),
                backgroundImage: item.authorAvatar.isNotEmpty ? NetworkImage(item.authorAvatar) : null,
                child: item.authorAvatar.isEmpty
                    ? const Icon(Icons.person, color: kNeonCyan, size: 26)
                    : null,
              ),
              Positioned(
                bottom: 0,
                right: 0,
                child: Container(
                  width: 14,
                  height: 14,
                  decoration: BoxDecoration(
                    color: kNeonCyan,
                    shape: BoxShape.circle,
                    border: Border.all(color: const Color(0xFF090710), width: 2),
                  ),
                  child: const Icon(Icons.check, size: 9, color: Colors.black),
                ),
              ),
            ],
          ),
          title: Row(
            children: [
              Text(
                item.authorName,
                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14.5),
              ),
              const SizedBox(width: 6),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1.5),
                decoration: BoxDecoration(
                  color: kNeonAmber.withOpacity(0.2),
                  borderRadius: BorderRadius.circular(4),
                  border: Border.all(color: kNeonAmber.withOpacity(0.6)),
                ),
                child: const Text('VIP', style: TextStyle(color: kNeonAmber, fontSize: 9.5, fontWeight: FontWeight.w900)),
              ),
            ],
          ),
          subtitle: Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Text(
              item.caption,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(color: Colors.white.withOpacity(0.7), fontSize: 12.5),
            ),
          ),
          trailing: Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            decoration: BoxDecoration(
              color: kNeonFuchsia.withOpacity(0.18),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: kNeonFuchsia.withOpacity(0.5)),
            ),
            child: const Text('مشاهدة', style: TextStyle(color: kNeonFuchsia, fontSize: 12, fontWeight: FontWeight.w700)),
          ),
          onTap: () => Navigator.pop(context, item),
        );
      },
    );
  }

  Widget _buildDiscoveryView() {
    return ListView(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      children: [
        // Recent searches section
        if (_recentSearches.isNotEmpty) ...[
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text(
                'عمليات البحث الأخيرة',
                style: TextStyle(color: Colors.white, fontSize: 14, fontWeight: FontWeight.w700),
              ),
              GestureDetector(
                onTap: () => setState(() => _recentSearches.clear()),
                child: Text(
                  'مسح الكل',
                  style: TextStyle(color: Colors.white.withOpacity(0.4), fontSize: 12),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: _recentSearches.map((tag) {
              return GestureDetector(
                onTap: () => _go(tag),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                  decoration: BoxDecoration(
                    color: const Color(0xFF1B142A),
                    borderRadius: BorderRadius.circular(16),
                    border: Border.all(color: Colors.white.withOpacity(0.12)),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Icon(Icons.history_rounded, color: Colors.white54, size: 14),
                      const SizedBox(width: 5),
                      Text(tag, style: const TextStyle(color: Colors.white70, fontSize: 12.5)),
                    ],
                  ),
                ),
              );
            }).toList(),
          ),
          const SizedBox(height: 22),
        ],

        // Trending Hashtags
        Row(
          children: [
            const Icon(Icons.local_fire_department_rounded, color: kNeonFuchsia, size: 20),
            const SizedBox(width: 6),
            const Text(
              'الهاشتاقات الأكثر تداولاً 🔥',
              style: TextStyle(color: Colors.white, fontSize: 14.5, fontWeight: FontWeight.w800),
            ),
          ],
        ),
        const SizedBox(height: 10),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: _trendingTags.map((tag) {
            return GestureDetector(
              onTap: () => _go(tag),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    colors: [const Color(0xFF22163A), const Color(0xFF140D26)],
                  ),
                  borderRadius: BorderRadius.circular(20),
                  border: Border.all(color: kNeonCyan.withOpacity(0.35)),
                  boxShadow: [
                    BoxShadow(color: kNeonCyan.withOpacity(0.08), blurRadius: 4),
                  ],
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      tag,
                      style: const TextStyle(color: kNeonCyan, fontSize: 13, fontWeight: FontWeight.w700),
                    ),
                    const SizedBox(width: 6),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
                      decoration: BoxDecoration(
                        color: kNeonFuchsia.withOpacity(0.2),
                        borderRadius: BorderRadius.circular(6),
                      ),
                      child: const Text('ترند', style: TextStyle(color: kNeonFuchsia, fontSize: 9.5, fontWeight: FontWeight.bold)),
                    ),
                  ],
                ),
              ),
            );
          }).toList(),
        ),

        const SizedBox(height: 24),

        // Recommended Creators
        Row(
          children: [
            const Icon(Icons.star_rounded, color: kNeonAmber, size: 20),
            const SizedBox(width: 6),
            const Text(
              'منشئو محتوى مقترحون لك',
              style: TextStyle(color: Colors.white, fontSize: 14.5, fontWeight: FontWeight.w800),
            ),
          ],
        ),
        const SizedBox(height: 10),
        Column(
          children: _recommendedCreators.map((c) {
            final isLive = c['live'] as bool;
            return Container(
              margin: const EdgeInsets.only(bottom: 10),
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: const Color(0xFF150F26),
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: Colors.white.withOpacity(0.08)),
              ),
              child: Row(
                children: [
                  Stack(
                    children: [
                      CircleAvatar(
                        radius: 22,
                        backgroundColor: const Color(0xFF2D1B4E),
                        child: Text(
                          c['name'][0],
                          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                        ),
                      ),
                      if (isLive)
                        Positioned(
                          bottom: 0,
                          left: 0,
                          right: 0,
                          child: Container(
                            padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 1),
                            decoration: BoxDecoration(
                              color: kNeonFuchsia,
                              borderRadius: BorderRadius.circular(4),
                            ),
                            child: const Text(
                              'LIVE',
                              textAlign: TextAlign.center,
                              style: TextStyle(color: Colors.white, fontSize: 8, fontWeight: FontWeight.w900),
                            ),
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Text(
                              c['name'] as String,
                              style: const TextStyle(color: Colors.white, fontSize: 13.5, fontWeight: FontWeight.bold),
                            ),
                            const SizedBox(width: 6),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
                              decoration: BoxDecoration(
                                color: kNeonAmber.withOpacity(0.2),
                                borderRadius: BorderRadius.circular(4),
                              ),
                              child: Text(
                                c['vip'] as String,
                                style: const TextStyle(color: kNeonAmber, fontSize: 9, fontWeight: FontWeight.bold),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 2),
                        Text(
                          '${c['tag']} • ${c['followers']} متابع',
                          style: TextStyle(color: Colors.white.withOpacity(0.5), fontSize: 12),
                        ),
                      ],
                    ),
                  ),
                  GestureDetector(
                    onTap: () {
                      ScaffoldMessenger.of(context).showSnackBar(
                        SnackBar(content: Text('تمت متابعة ${c['name']} بنجاح ✨')),
                      );
                    },
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                      decoration: BoxDecoration(
                        gradient: const LinearGradient(colors: [kNeonFuchsia, kNeonCyan]),
                        borderRadius: BorderRadius.circular(14),
                      ),
                      child: const Text(
                        'متابعة',
                        style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.bold),
                      ),
                    ),
                  ),
                ],
              ),
            );
          }).toList(),
        ),
      ],
    );
  }
}
