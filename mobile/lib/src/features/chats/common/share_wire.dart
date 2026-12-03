import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/api.dart';

class ShareKind {
  const ShareKind({required this.prefix, required this.kind, required this.label});

  final String prefix;

  final String kind;

  final String Function() label;
}

class ShareWire {
  const ShareWire._({required this.kind, required this.title, required this.id});

  static final List<ShareKind> _kinds = [];

  static void register(ShareKind kind) {
    _kinds.removeWhere((k) => k.prefix == kind.prefix);
    _kinds.add(kind);
  }

  @visibleForTesting
  static void clearKinds() => _kinds.clear();

  static ShareKind? _of(String? body) {
    if (body == null) return null;
    for (final k in _kinds) {
      if (body.startsWith(k.prefix)) return k;
    }
    for (final e in Places.entries('chat.shared_item')) {
      final prefix = e.get<String>('prefix');
      final label = e.get<String Function()>('label');
      if (prefix != null && label != null && body.startsWith(prefix)) {
        return ShareKind(prefix: prefix, kind: e.id, label: label);
      }
    }
    return null;
  }

  final String kind;

  final String title;

  final String id;

  static bool looksLikeShare(String? body) => _of(body) != null;

  static ShareWire? parse(String? body) {
    final k = _of(body);
    if (k == null) return null;
    final parts = body!.split(':');
    if (parts.length < 5 || parts.last != k.kind) return null;
    final id = parts[parts.length - 2].trim();
    if (int.tryParse(id) == null) return null;
    final title = parts.sublist(2, parts.length - 2).join(':').replaceAll('\n', '').trim();
    return ShareWire._(kind: k.kind, title: title, id: id);
  }

  static String? previewText(String? body) {
    final k = _of(body);
    if (k == null) return ChatLinks.previewOf(body);
    final title = parse(body)?.title ?? '';
    final label = k.label();
    return title.isEmpty ? '🔗 $label' : '🔗 $label · $title';
  }
}
