import 'package:flutter/material.dart';

import '../theme/app_themes.dart';
import 'room_interactions.dart';

/// زر تفاعلات الغرفة كما في الحزمة: أيقونة النرد، وعند الضغط تظهر ثلاث
/// بلاطات متراكبة عموديًا (الرقم المحظوظ، حجر ورقة مقص، النرد).
class RoomInteractionsButton extends StatelessWidget {
  const RoomInteractionsButton({super.key, required this.onPlay});

  final ValueChanged<RoomInteractionKind> onPlay;

  void _open(BuildContext context) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      elevation: 0,
      builder: (sheetContext) {
        Widget tile(RoomInteractionKind kind) {
          return GestureDetector(
            onTap: () {
              Navigator.pop(sheetContext);
              onPlay(kind);
            },
            child: Container(
              margin: const EdgeInsets.symmetric(vertical: 4),
              padding:
                  const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              decoration: BoxDecoration(
                color: HL.card,
                borderRadius: BorderRadius.circular(14),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Image.asset(kind.tileAsset, height: 34, width: 34),
                  const SizedBox(width: 12),
                  Text(
                    kind.label,
                    style: TextStyle(
                      color: HL.text,
                      fontSize: 15,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ],
              ),
            ),
          );
        }

        return SafeArea(
          child: Align(
            alignment: Alignment.bottomCenter,
            heightFactor: 1,
            child: Padding(
              padding: const EdgeInsets.only(bottom: 16, right: 16, left: 16),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  tile(RoomInteractionKind.lucky),
                  tile(RoomInteractionKind.rps),
                  tile(RoomInteractionKind.dice),
                ],
              ),
            ),
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: 'تفاعلات الغرفة',
      child: GestureDetector(
        onTap: () => _open(context),
        child: Image.asset(
          RoomInteractionAssets.dicesIcon,
          height: 35,
          width: 35,
          color: Colors.white,
        ),
      ),
    );
  }
}
