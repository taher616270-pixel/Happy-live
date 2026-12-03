import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/widgets/identity/identity_tags.dart';
import 'package:general/src/core/widgets/identity/identity_blocks.dart';
import 'package:general/src/core/widgets/identity/identity_chip.dart';
import 'package:general/src/core/widgets/identity/identity_directory.dart';
import 'package:general/src/core/widgets/identity/identity_header_block.dart';
import 'package:general/src/core/widgets/identity/identity_row.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';

/// The whole identity of a user, one block: the row (flag, age/gender, ID, then the marks), under it the tags (wrap, then scroll), under them the strip.
/// A part nobody fills takes no room. The screens put this and nothing of their own next to the name.
class IdentityBlock extends StatelessWidget {
  const IdentityBlock({
    super.key,
    required this.subject,
    this.surface = IdentitySurface.surface,
    this.dense = false,
    this.copyable = true,
    this.showId = true,
    this.centered = false,
    this.reserveWhileLoading = false,
    this.onTapStrip,
  });

  final IdentitySubject subject;
  final IdentitySurface surface;
  final bool dense;
  final bool copyable;
  final bool showId;
  final bool centered;

  /// A sheet as tall as its data keeps the space of one strip line below the row until the first read is answered (a failed read gives it back), so what
  /// the directory brings does not push the sheet up by a whole strip; once answered, the block is as tall as what it got.
  final bool reserveWhileLoading;
  final VoidCallback? onTapStrip;

  @override
  Widget build(BuildContext context) {
    final id = subject.userId;
    if (id == null || id.isEmpty || identityDataSources.visible().isEmpty) return _draw(subject, waiting: false);
    // the one listener of this user: the row, the tags and the strip all get the loaded subject from here
    return ValueListenableBuilder<Map<String, Map<String, Object?>>>(
      valueListenable: IdentityDirectory.instance.watch(id),
      builder: (context, loaded, _) => _draw(loaded.isEmpty ? subject : subject.withLoaded(loaded), waiting: reserveWhileLoading && IdentityDirectory.instance.waiting(id)),
    );
  }

  Widget _draw(IdentitySubject subject, {required bool waiting}) {
    final gap = IdentityTokens.runGap.h;
    final align = centered ? WrapAlignment.center : WrapAlignment.start;
    final cross = centered ? CrossAxisAlignment.center : CrossAxisAlignment.start;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: cross,
      children: [
        // two rows (the flag, age and ID; then the levels) and, beside both, the lead mark (the rank badge) large; with none, the rows take the whole width
        Row(
          crossAxisAlignment: CrossAxisAlignment.center,
          children: [
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: cross,
                children: [
                  IdentityRow(
                    key: const ValueKey('identity_block_chips'),
                    subject: subject,
                    surface: surface,
                    dense: dense,
                    copyable: copyable,
                    showId: showId,
                    marks: false,
                    listens: false,
                    alignment: align,
                  ),
                  IdentityRow(
                    key: const ValueKey('identity_block_marks'),
                    subject: subject,
                    surface: surface,
                    dense: dense,
                    chips: false,
                    leadMarks: false,
                    markHeight: IdentityTokens.headerMark,
                    listens: false,
                    topGap: gap,
                    alignment: align,
                  ),
                ],
              ),
            ),
            IdentityLeadMark(key: const ValueKey('identity_block_lead'), subject: subject, height: IdentityTokens.sheetLead, maxWidth: IdentityTokens.sheetLeadMaxWidth, onPhoto: surface == IdentitySurface.photo),
          ],
        ),
        ConstrainedBox(
          constraints: BoxConstraints(minHeight: waiting ? (IdentityTokens.runGap.h + IdentityTokens.stripItem.w) : 0),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: cross,
            children: [
              IdentityTags(subject: subject, listens: false, topGap: gap, alignment: align),
              IdentityStrip(subject: subject, listens: false, topGap: gap, centered: centered, onTap: onTapStrip),
            ],
          ),
        ),
      ],
    );
  }
}
