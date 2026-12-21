import 'package:flutter/material.dart';

/// TGParty mic-mode picker (choose_mode_room.dart): black 80% sheet,
/// height screen/1.8, title «اختر وضع المايك المناسب», mode cards two
/// per row with drawn seat previews. Tapping a card picks it and
/// closes, as in TGParty. The ids are the mic_layout ids (m9/m22/m16/
/// m12/m8/m2/m20); this sheet only names and previews them.
Future<String?> showMicCountSheet(BuildContext context,
    {required String currentId}) {
  return showModalBottomSheet<String>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => Directionality(
      textDirection: TextDirection.rtl,
      child: MicCountSheet(currentId: currentId),
    ),
  );
}

class _MicMode {
  final String id;
  final String name;

  /// Seat rows as drawn in the preview; false is an empty slot
  /// (the host alone in his row, seat 2 alone beside him in m22).
  final List<List<bool>> rows;
  const _MicMode(this.id, this.name, this.rows);
}

List<bool> _row(int seats) => List.filled(seats, true);

final List<_MicMode> _modes = [
  _MicMode('m9', 'كلاسيكي 9 مقاعد', [
    const [false, true, false],
    _row(4),
    _row(4),
  ]),
  _MicMode('m22', '22 مقعدًا', [
    const [false, false, true, false, true],
    _row(5),
    _row(5),
    _row(5),
    _row(5),
  ]),
  _MicMode('m16', '16 مقعدًا', [_row(4), _row(4), _row(4), _row(4)]),
  _MicMode('m12', '12 مقعدًا', [_row(4), _row(4), _row(4)]),
  _MicMode('m8', '8 مقاعد', [_row(4), _row(4)]),
  _MicMode('m2', 'مقعدان', [_row(2)]),
  _MicMode('m20', 'Star 20', [_row(5), _row(5), _row(5), _row(5)]),
];

class MicCountSheet extends StatelessWidget {
  final String currentId;
  const MicCountSheet({super.key, required this.currentId});

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.sizeOf(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(color: Colors.black.withValues(alpha: 0.8)),
      child: SizedBox(
        height: size.height / 1.8,
        child: Column(
          children: [
            SizedBox(
              height: 46,
              width: double.infinity,
              child: Center(
                child: Text(
                  'اختر وضع المايك المناسب',
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w500,
                    color: Colors.white.withValues(alpha: 0.9),
                  ),
                ),
              ),
            ),
            Expanded(
              child: SingleChildScrollView(
                physics: const BouncingScrollPhysics(),
                child: Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  alignment: WrapAlignment.center,
                  children: [
                    for (final mode in _modes)
                      _ModeCard(
                        mode: mode,
                        isSelected: mode.id == currentId,
                        onTap: () => Navigator.pop(context, mode.id),
                      ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 24),
          ],
        ),
      ),
    );
  }
}

class _ModeCard extends StatelessWidget {
  final _MicMode mode;
  final bool isSelected;
  final VoidCallback onTap;
  const _ModeCard(
      {required this.mode, required this.isSelected, required this.onTap});

  // RoomColors.textForgetColor in TGParty.
  static const _accent = Color(0xFF4D4D4D);

  @override
  Widget build(BuildContext context) {
    final cardWidth = (MediaQuery.sizeOf(context).width - 80) / 2;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Container(
        width: cardWidth,
        height: cardWidth * 1.2,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(12),
          color: isSelected
              ? _accent.withValues(alpha: 0.15)
              : Colors.white.withValues(alpha: 0.06),
          border: Border.all(
            color: isSelected ? _accent : Colors.white.withValues(alpha: 0.15),
            width: isSelected ? 1.5 : 0.5,
          ),
        ),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Expanded(
              child: Padding(
                padding: const EdgeInsets.all(8),
                child: _SeatGrid(rows: mode.rows),
              ),
            ),
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Text(
                mode.name,
                textAlign: TextAlign.center,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 9,
                  fontWeight: FontWeight.w500,
                  color: isSelected
                      ? Colors.white
                      : Colors.white.withValues(alpha: 0.6),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Drawn seat preview: a 20px white-40% disc with the seat chair at
/// white 50% inside, one per seat in its rows (TGParty _SeatGrid).
class _SeatGrid extends StatelessWidget {
  final List<List<bool>> rows;
  const _SeatGrid({required this.rows});

  @override
  Widget build(BuildContext context) {
    return FittedBox(
      fit: BoxFit.scaleDown,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          for (final row in rows)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  for (final seat in row)
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 4),
                      child:
                          seat ? _dot() : const SizedBox(width: 20, height: 20),
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }

  Widget _dot() {
    return Container(
      width: 20,
      height: 20,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: Colors.white.withValues(alpha: 0.4),
      ),
      child: Center(
        child: Image.asset(
          'assets/tgparty/rooms/seat.png',
          width: 10,
          height: 10,
          color: Colors.white.withValues(alpha: 0.5),
          colorBlendMode: BlendMode.srcIn,
        ),
      ),
    );
  }
}
