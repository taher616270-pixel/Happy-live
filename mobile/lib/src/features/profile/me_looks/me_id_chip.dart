import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/identity/identity_chip.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';

/// The ID of the Me page in the one identity chip (core/widgets/identity): a tap copies what is drawn (the special ID, else the UID) and says so.
/// [prefix] is the text before the ID in the looks that write it ("UID:"); [textKey] is the key of the text itself.
class MeIdChip extends StatelessWidget {
  const MeIdChip({super.key, required this.id, this.prefix = '', this.textKey, this.surface = IdentitySurface.surface});

  final String id;
  final String prefix;
  final Key? textKey;
  final IdentitySurface surface;

  void _copy(BuildContext context) {
    Clipboard.setData(ClipboardData(text: id));
    AppToast.success(context, StringManager.theTextHasBeenCopied.tr());
  }

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => _copy(context),
      child: IdentityChip(
        surface: surface,
        content: IdentityChipContent(
          ltr: true,
          leading: const Icon(Icons.copy),
          child: Text('$prefix$id', key: textKey, maxLines: 1, overflow: TextOverflow.ellipsis),
        ),
      ),
    );
  }
}
