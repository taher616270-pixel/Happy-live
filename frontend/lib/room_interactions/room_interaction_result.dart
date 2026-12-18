import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_svga/flutter_svga.dart';

import '../pack_assets/pack_asset_bundle.dart';
import 'room_interactions.dart';

/// عرض نتيجة اللعبة السريعة في شات الغرفة كما في الحزمة:
/// حركة قصيرة (SVGA للرقم المحظوظ) ثم الوجه النهائي بحجم 35.
class RoomInteractionResult extends StatefulWidget {
  const RoomInteractionResult({
    super.key,
    required this.kind,
    required this.value,
  });

  final RoomInteractionKind kind;

  /// dice: 1..6، rps: 0..2، lucky: أرقام مثل 483.
  final String value;

  @override
  State<RoomInteractionResult> createState() => _RoomInteractionResultState();
}

class _RoomInteractionResultState extends State<RoomInteractionResult>
    with SingleTickerProviderStateMixin {
  SVGAAnimationController? _svgaController;
  bool _showFinal = false;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    final delay = widget.kind == RoomInteractionKind.rps
        ? const Duration(seconds: 3)
        : const Duration(milliseconds: 1500);
    _timer = Timer(delay, () {
      if (mounted) setState(() => _showFinal = true);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Widget _finalFace() {
    switch (widget.kind) {
      case RoomInteractionKind.dice:
        final v = int.tryParse(widget.value) ?? 1;
        return Image.asset(RoomInteractionAssets.diceFace(v),
            width: 35, height: 35);
      case RoomInteractionKind.rps:
        final v = int.tryParse(widget.value) ?? 0;
        return Image.asset(RoomInteractionAssets.rpsFace(v),
            width: 35, height: 35);
      case RoomInteractionKind.lucky:
        final digits =
            widget.value.replaceAll(RegExp(r'[^1-9]'), '').split('');
        return Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text('الرقم المحظوظ',
                style: TextStyle(color: Colors.white, fontSize: 12)),
            const SizedBox(width: 10),
            for (final d in digits.take(3))
              Image.asset(RoomInteractionAssets.luckyDigit(int.parse(d)),
                  width: 22, height: 35, fit: BoxFit.contain),
          ],
        );
    }
  }

  @override
  void dispose() {
    _svgaController?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_showFinal) return Center(child: _finalFace());
    if (widget.kind == RoomInteractionKind.lucky) {
      final bytes = PackAssetBundle.packBytes(RoomInteractionAssets.luckySvga);
      if (bytes != null) {
        _svgaController ??= SVGAAnimationController(vsync: this);
        if (_svgaController!.videoItem == null) {
          SVGAParser.shared.decodeFromBuffer(bytes).then((videoItem) {
            if (!mounted) {
              videoItem.dispose();
              return;
            }
            _svgaController!
              ..videoItem = videoItem
              ..repeat();
          });
        }
        return SizedBox(
          height: 35,
          child: SVGAImage(_svgaController!, fit: BoxFit.contain),
        );
      }
      return SizedBox(
        height: 35,
        child: SVGAEasyPlayer(
          assetsName: RoomInteractionAssets.luckySvga,
          fit: BoxFit.contain,
          loops: true,
        ),
      );
    }
    return SizedBox(
      width: 35,
      height: 35,
      child: Image.asset(widget.kind.tileAsset, fit: BoxFit.contain),
    );
  }
}
