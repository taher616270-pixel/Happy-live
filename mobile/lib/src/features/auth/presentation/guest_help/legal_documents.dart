import 'package:flutter_widget_from_html_core/flutter_widget_from_html_core.dart';
import 'package:general/src/core/index.dart';

/// The two texts the signed-out screens link to. They come from the public
/// `GET /legal/<kind>` (no session needed), written by the owner in the panel.
enum LegalKind {
  privacy('privacy', EndPoints.legalPrivacy),
  terms('terms', EndPoints.legalTerms);

  const LegalKind(this.path, this.endpoint);
  final String path;
  final String endpoint;
}

class LegalDocuments {
  LegalDocuments._();

  static final Map<String, String> _cache = {};

  /// Arabic readers get the Arabic text, everyone else the English one.
  static String get _lang => AppLanguage.code == 'ar' ? 'ar' : 'en';

  /// The HTML text, or '' when the panel left it empty or it could not be read.
  /// Only a real answer is remembered, so a failed read is tried again.
  static Future<String> load(LegalKind kind, {DioFactory? dio}) async {
    final key = '${kind.path}:$_lang';
    final cached = _cache[key];
    if (cached != null) return cached;
    try {
      final response = await (dio ?? di<DioFactory>()).get(
        kind.endpoint,
        queryParameters: {'lang': _lang},
      );
      final body = response.data;
      final data = body is Map ? body['data'] : null;
      final text = data is Map && data['text'] is String
          ? (data['text'] as String).trim()
          : '';
      _cache[key] = text;
      return text;
    } catch (_) {
      return '';
    }
  }
}

/// One legal text in its own screen.
class LegalPage extends StatefulWidget {
  const LegalPage({super.key, required this.kind});

  final LegalKind kind;

  @override
  State<LegalPage> createState() => _LegalPageState();
}

class _LegalPageState extends State<LegalPage> {
  late final Future<String> _text = LegalDocuments.load(widget.kind);

  @override
  Widget build(BuildContext context) {
    final title = widget.kind == LegalKind.terms
        ? StringManager.termsOfService
        : StringManager.privacyPolicy;
    return AppScaffold(
      title: title.tr(),
      body: FutureBuilder<String>(
        future: _text,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const AppLoading.panel();
          }
          final text = snapshot.data ?? '';
          if (text.isEmpty) {
            return const AppEmptyState();
          }
          return SingleChildScrollView(
            padding: context.paddingSymmetric(horizontal: 20, vertical: 10),
            child: HtmlWidget(
              text,
              onTapUrl: (url) async {
                await Methods.safeLaunchUrl(url);
                return true;
              },
              textStyle: context.bodyLarge.colorExt(ColorManager.textPrimary),
            ),
          );
        },
      ),
    );
  }
}
