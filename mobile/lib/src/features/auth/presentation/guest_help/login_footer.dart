import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/presentation/guest_help/legal_documents.dart';

/// "By signing up you agree to the Terms of Service • Privacy Policy" under the sign-in
/// buttons. Each name opens its own screen, and a name whose text the panel left empty
/// is not drawn (nor the sentence, when neither is).
class LoginLegalLinks extends StatefulWidget {
  const LoginLegalLinks({
    super.key,
    required this.textColor,
    required this.underlineColor,
    this.fontSize = 13,
    this.loader,
    this.above,
    this.linkColor,
  });

  final Color textColor;
  final Color underlineColor;

  /// The names' own colour; null = the sentence's.
  final Color? linkColor;
  final double fontSize;

  /// Drawn over the sentence only while the sentence is: a divider that would
  /// otherwise hang over nothing.
  final Widget? above;

  /// Test seam: how a text is read.
  final Future<String> Function(LegalKind kind)? loader;

  @override
  State<LoginLegalLinks> createState() => _LoginLegalLinksState();
}

class _LoginLegalLinksState extends State<LoginLegalLinks> {
  bool _hasTerms = false;
  bool _hasPrivacy = false;

  @override
  void initState() {
    super.initState();
    final load = widget.loader ?? LegalDocuments.load;
    load(LegalKind.terms).then((t) {
      if (mounted) setState(() => _hasTerms = t.isNotEmpty);
    });
    load(LegalKind.privacy).then((t) {
      if (mounted) setState(() => _hasPrivacy = t.isNotEmpty);
    });
  }

  Widget _link(String key, VoidCallback onTap, Key testKey) => InkWell(
        key: testKey,
        onTap: onTap,
        child: Padding(
          padding: EdgeInsets.symmetric(vertical: AppSpace.xs.h),
          child: Text(
            key.tr(),
            softWrap: false,
            style: TextStyle(
              color: widget.linkColor,
              decoration: TextDecoration.underline,
              decorationColor: widget.underlineColor,
            ),
          ),
        ),
      );

  @override
  Widget build(BuildContext context) {
    if (!_hasTerms && !_hasPrivacy) return const SizedBox.shrink();
    final style =
        context.bodyMedium.size(widget.fontSize).colorExt(widget.textColor);
    final content = DefaultTextStyle.merge(
      style: style,
      textAlign: TextAlign.center,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          // The sentence is one line of its own; the two names sit under it, each one a
          // piece that is never broken across lines.
          Text(StringManager.bySigningUp.tr().trim(), textAlign: TextAlign.center),
          AppSpace.xs.hBox,
          Wrap(
            alignment: WrapAlignment.center,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: 8,
            children: [
              if (_hasTerms)
                _link(StringManager.termsOfService,
                    () => context.pushNamedRoute(Routes.legalTerms),
                    const ValueKey('legal_terms_link')),
              if (_hasTerms && _hasPrivacy) const Text('•'),
              if (_hasPrivacy)
                _link(StringManager.privacyPolicy_,
                    () => context.pushNamedRoute(Routes.legalPrivacy),
                    const ValueKey('legal_privacy_link')),
            ],
          ),
        ],
      ),
    );
    final above = widget.above;
    if (above == null) return Center(child: content);
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [above, Center(child: content)],
    );
  }
}

/// Language choice on the sign-in screens: only the languages the panel has on. The
/// screen redraws in the new language at once and the choice is kept (AppLanguage.change).
class LoginLanguageButton extends StatefulWidget {
  const LoginLanguageButton({super.key, this.color});

  final Color? color;

  @override
  State<LoginLanguageButton> createState() => _LoginLanguageButtonState();
}

class _LoginLanguageButtonState extends State<LoginLanguageButton> {
  @override
  void initState() {
    super.initState();
    LanguageCatalog.load().then((_) {
      if (mounted) setState(() {});
    });
  }

  @override
  Widget build(BuildContext context) {
    final color = widget.color ?? AppRole.onDark;
    final languages = LanguageCatalog.available();
    if (languages.length < 2) return const SizedBox.shrink();
    return PopupMenuButton<String>(
      key: const ValueKey('login_language_button'),
      tooltip: StringManager.language.tr(),
      icon: Icon(Icons.language_rounded, color: color, size: 28),
      onSelected: (code) async {
        final changed = await AppLanguage.change(context, code);
        if (!changed && context.mounted) {
          AppToast.error(context, StringManager.languageDownloadFailed.tr());
        }
      },
      itemBuilder: (_) => [
        for (final l in languages)
          PopupMenuItem<String>(
            value: l.code,
            height: 48,
            child: Row(
              children: [
                SizedBox(
                  width: 24,
                  child: l.code == AppLanguage.code
                      ? const Icon(Icons.check_rounded, size: 20)
                      : null,
                ),
                SizedBox(width: AppSpace.md.w),
                // One weight for every language; the Arabic script is drawn smaller at the
                // same size, so it gets two points more to read as large as the Latin names.
                Text(
                  l.nativeName,
                  style: TextStyle(
                      fontSize: l.isRtl ? 18 : 16, fontWeight: FontWeight.w400),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
