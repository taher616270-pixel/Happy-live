import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../cannon/cannon_art.dart';
import '../cannon/cannon_sheet.dart';
import '../widgets/centered_notification.dart';
import 'kick_log_sheet.dart';
import 'room_tools_api.dart';
import 'room_tools_controller.dart';
import 'room_tools_icons.dart';
import 'room_tools_models.dart';

// TGParty pinned colors (mobile legacy_colors.dart PinnedColors).
const _sheet = Color(0xD90A0A0F); // sheet: translucent black
const _iconBg = Color(0x14FFFFFF); // sheetIconBg
const _gold = Color(0xFFF0D060);
const _surface = Color(0xFF05060A);

Future<void> showRoomToolsSheet(
    BuildContext context, RoomToolsController controller) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (sheetCtx) => Directionality(
      textDirection: TextDirection.rtl,
      child: _RoomToolsSheet(controller: controller, host: context),
    ),
  );
}

class _RoomToolsSheet extends StatelessWidget {
  final RoomToolsController controller;
  final BuildContext host;
  const _RoomToolsSheet({required this.controller, required this.host});

  void _run(BuildContext sheetCtx, ToolCb cb) {
    Navigator.of(sheetCtx).pop();
    Future.microtask(() {
      if (!host.mounted) return;
      cb(host);
    });
  }

  void _notify(String text) {
    if (!host.mounted) return;
    showCenteredNotification(host, SnackBar(content: Text(text)));
  }

  Widget _material(IconData icon) => Icon(icon, color: Colors.white, size: 33);

  /// TGParty order (basic_tool_dialog.dart): speaker, then the room
  /// tools each under its own condition, then this app's other real
  /// tools. A tool with no wired callback is not shown at all.
  List<RoomTool> _tools(BuildContext sheetCtx) {
    final a = controller.actions;
    final c = controller;
    RoomTool tool(String id, String label, Widget icon, VoidCallback onTap) =>
        RoomTool(id: id, label: label, icon: icon, onTap: onTap);
    RoomTool? simple(String id, String label, Widget icon, ToolCb? cb) =>
        cb == null ? null : tool(id, label, icon, () => _run(sheetCtx, cb));

    return <RoomTool?>[
      // Speaker: first tile in the classic bar (in picture-icons it
      // lives in the bar itself). Label follows the live state.
      if (a.onSpeakerToggle != null)
        tool(
          'speaker',
          c.speakerOn ? 'إيقاف الصوت' : 'تشغيل الصوت',
          RoomToolIcon(c.speakerOn ? 'volume' : 'volume_off', size: 30),
          () async {
            if (!await c.toggleSpeaker()) _notify('تعذر تغيير حالة الصوت');
          },
        ),
      // Lock/unlock the room: owner only, 6-digit PIN.
      if (c.role.isOwner)
        tool(
          'lock',
          c.loadingLock
              ? 'جارٍ التحميل'
              : !c.lockReady
                  ? 'إعادة تحميل القفل'
                  : (c.locked ? 'فتح الغرفة' : 'قفل الغرفة'),
          const RoomToolIcon('lock_room'),
          () => _openRoomLock(sheetCtx),
        ),
      // Background and seat shape: owner, or an admin (TGParty also
      // checks the admin's background permission; roles here carry no
      // per-permission split yet).
      if (c.role.canManage)
        simple('background', 'خلفية الغرفة',
            const RoomToolIcon('theme', size: 35), a.background),
      if (c.role.canManage)
        simple(
          'seatShape',
          'شكل المقعد',
          Image.asset('assets/tgparty/rooms/seat.png',
              width: 33,
              height: 33,
              color: Colors.white,
              colorBlendMode: BlendMode.srcIn),
          a.seatShape,
        ),
      // Mic mode: owner only.
      if (c.role.isOwner)
        simple(
            'micMode', 'وضع المايك', const RoomToolIcon('mic_mode'), a.micMode),
      // Effects: everyone.
      if (a.effects != null)
        tool('effects', 'التأثيرات', const RoomToolIcon('effects'), () {
          Navigator.of(sheetCtx).pop();
          Future.microtask(() {
            if (host.mounted) _showEffectsSheet(host, a.effects!);
          });
        }),
      // Clean comments: owner or admin, with confirmation.
      if (c.role.canManage && a.clearChat != null)
        tool(
            'clearChat',
            'تنظيف التعليقات',
            const RoomToolIcon('clear_chat', size: 35),
            () => _confirmClear(sheetCtx)),
      // Moderators: owner only. Banned: owner or admin.
      if (c.role.isOwner)
        simple('moderators', 'المشرفون', const RoomToolIcon('admins'),
            a.moderators),
      if (c.role.canManage)
        simple('bannedUsers', 'المحظورون', const RoomToolIcon('user_block'),
            a.bannedUsers),
      // Lock/unlock comments: owner or any admin; the label flips live
      // and the sheet stays open, as in TGParty.
      if (c.role.canManage && a.onCommentsLockToggle != null)
        tool(
          'lockComments',
          c.commentsLocked ? 'فتح التعليقات' : 'قفل التعليقات',
          const RoomToolIcon('close_comments', size: 25),
          () async {
            if (!await c.toggleCommentsLock()) {
              _notify('تعذر تغيير حالة التعليقات');
            }
          },
        ),

      // This app's other real tools, named for where they go.
      simple('counter', 'عدّاد', _material(Icons.shield_rounded), a.counter),
      if (c.role.canManage)
        simple(
          'pk',
          'PK',
          const Text('PK',
              style: TextStyle(
                  color: Colors.white,
                  fontSize: 24,
                  fontWeight: FontWeight.w900,
                  fontStyle: FontStyle.italic)),
          a.pk,
        ),
      tool('salute', 'تحية', const CannonArt(level: 1, size: 36), () {
        Navigator.of(sheetCtx).pop();
        Future.microtask(() {
          if (!host.mounted) return;
          if (a.salute != null) {
            a.salute!(host);
          } else {
            showCannonSheet(host, roomId: c.roomId, onSendGift: a.onOpenGifts);
          }
        });
      }),
      simple('games', 'مركز الألعاب', const RoomToolIcon('games', tint: null),
          a.games),
      simple(
          'music',
          'الموسيقى',
          Image.asset('assets/music/music.png', width: 33, height: 33),
          a.music),
      simple('soundEffect', 'مؤثر صوتي', _material(Icons.graphic_eq_rounded),
          a.soundEffect),
      tool('share', 'مشاركة', const RoomToolIcon('share'), () async {
        await Clipboard.setData(ClipboardData(
            text: '${RoomToolsConfig.shareBase}/room/${c.roomId}'));
        if (sheetCtx.mounted) Navigator.of(sheetCtx).pop();
        _notify('تم نسخ رابط الغرفة');
      }),
      if (c.role.canManage)
        simple('settings', 'إعدادات الغرفة', _material(Icons.tune_rounded),
            a.settings),
      if (c.role.canManage && a.onChatTabsToggle != null)
        tool(
          'chatTabs',
          c.chatTabsEnabled ? 'تبويبات الدردشة: مفعّلة' : 'تبويبات الدردشة',
          _material(Icons.tab_rounded),
          () async {
            if (!await c.toggleChatTabs())
              _notify('تعذر تغيير تبويبات الدردشة');
          },
        ),
      simple('activity', 'نشاط الغرفة', _material(Icons.flag_outlined),
          a.activity),
      if (c.role.canManage)
        tool('kickLog', 'سجل الطرد',
            _material(Icons.person_remove_alt_1_rounded), () {
          Navigator.of(sheetCtx).pop();
          Future.microtask(() {
            if (host.mounted) showKickLogSheet(host, c.roomId);
          });
        }),
      if (a.onMicToggle != null)
        tool(
          'mic',
          c.micOpen ? 'المايك مفتوح' : 'المايك مغلق',
          Image.asset(
            c.micOpen
                ? 'assets/tgparty/rooms/mic_on.webp'
                : 'assets/tgparty/rooms/mic_off.webp',
            width: 33,
            height: 33,
          ),
          () async {
            if (!await c.toggleMic()) _notify('تعذر تغيير حالة المايك');
          },
        ),
    ].whereType<RoomTool>().toList();
  }

  Future<void> _openRoomLock(BuildContext sheetCtx) async {
    final c = controller;
    if (c.loadingLock || c.lockBusy) return;
    if (!c.lockReady) {
      await c.refreshLock();
      _notify(c.lockReady ? 'تم تحديث حالة القفل' : 'تعذر تحميل حالة القفل');
      return;
    }
    Navigator.of(sheetCtx).pop();
    if (!host.mounted) return;
    if (c.locked) {
      final confirmed = await _confirm(
        host,
        title: 'فتح الغرفة',
        description: 'هل تريد فتح الغرفة وإلغاء الرقم السري؟',
        confirmLabel: 'فتح الغرفة',
      );
      if (confirmed != true) return;
      final ok = await c.toggleLock();
      _notify(ok ? 'تم فتح الغرفة' : 'تعذر فتح الغرفة');
      return;
    }
    final ok = await showModalBottomSheet<bool>(
      context: host,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => Directionality(
        textDirection: TextDirection.rtl,
        child: _LockRoomPinSheet(controller: c),
      ),
    );
    if (ok == true) _notify('تم قفل الغرفة بنجاح');
  }

  void _confirmClear(BuildContext sheetCtx) async {
    final confirmed = await _confirm(
      sheetCtx,
      title: 'تنظيف التعليقات',
      description: 'هل أنت متأكد من حذف التعليقات؟',
      confirmLabel: 'تأكيد',
    );
    if (confirmed != true || !sheetCtx.mounted) return;
    final clearChat = controller.actions.clearChat;
    if (clearChat != null) _run(sheetCtx, clearChat);
  }

  Future<bool?> _confirm(
    BuildContext context, {
    required String title,
    required String description,
    required String confirmLabel,
  }) {
    return showDialog<bool>(
      context: context,
      builder: (dialogContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: AlertDialog(
          backgroundColor: Colors.white,
          shape:
              RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: Text(title,
              style: const TextStyle(
                  color: Color(0xFF14110A),
                  fontSize: 16,
                  fontWeight: FontWeight.w700)),
          content: Text(description,
              style: const TextStyle(color: Color(0xFF707070), fontSize: 14)),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, false),
              child: const Text('إلغاء',
                  style: TextStyle(color: Color(0xFF14110A))),
            ),
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, true),
              style: TextButton.styleFrom(
                  backgroundColor: _gold, foregroundColor: Colors.white),
              child: Text(confirmLabel),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      constraints:
          BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.62),
      padding: EdgeInsets.fromLTRB(
          10, 0, 10, MediaQuery.paddingOf(context).bottom + 12),
      decoration: const BoxDecoration(
        color: _sheet,
        borderRadius: BorderRadius.vertical(top: Radius.circular(14)),
      ),
      child: ListenableBuilder(
        listenable: controller,
        builder: (context, _) {
          final tools = _tools(context);
          return SingleChildScrollView(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const SizedBox(height: 8),
                const Padding(
                  padding: EdgeInsetsDirectional.only(start: 10, top: 8),
                  child: Text('الأدوات الأساسية',
                      style: TextStyle(
                          color: Colors.white,
                          fontSize: 18,
                          fontWeight: FontWeight.bold)),
                ),
                const SizedBox(height: 8),
                GridView.builder(
                  shrinkWrap: true,
                  padding: EdgeInsets.zero,
                  physics: const NeverScrollableScrollPhysics(),
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 4,
                    crossAxisSpacing: 5,
                    mainAxisSpacing: 5,
                    childAspectRatio: 1,
                  ),
                  itemCount: tools.length,
                  itemBuilder: (_, index) =>
                      Center(child: _Tile(tool: tools[index])),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

/// BasicToolItem: icon 33 in a rounded disc (white 8%, radius 30,
/// padding 9), name 12 under it, tile width 90.
class _Tile extends StatelessWidget {
  final RoomTool tool;
  const _Tile({required this.tool});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: BorderRadius.circular(16),
      onTap: tool.onTap,
      child: Container(
        width: 90,
        padding: const EdgeInsets.all(2),
        margin: const EdgeInsets.only(top: 3),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              padding: const EdgeInsets.all(9),
              decoration: BoxDecoration(
                  color: _iconBg, borderRadius: BorderRadius.circular(30)),
              child: tool.icon,
            ),
            const SizedBox(height: 4),
            Text(
              tool.label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              textAlign: TextAlign.center,
              style: const TextStyle(color: Colors.white, fontSize: 12),
            ),
          ],
        ),
      ),
    );
  }
}

/// TGParty lock sheet (lock_room_dialog.dart): white, top radius 20,
/// gold lock, «أدخل الرقم السري», 6 PIN boxes, cancel / gold confirm.
class _LockRoomPinSheet extends StatefulWidget {
  final RoomToolsController controller;
  const _LockRoomPinSheet({required this.controller});

  @override
  State<_LockRoomPinSheet> createState() => _LockRoomPinSheetState();
}

class _LockRoomPinSheetState extends State<_LockRoomPinSheet> {
  final _fields = List.generate(6, (_) => TextEditingController());
  final _focus = List.generate(6, (_) => FocusNode());
  bool _saving = false;

  @override
  void dispose() {
    for (final f in _fields) {
      f.dispose();
    }
    for (final f in _focus) {
      f.dispose();
    }
    super.dispose();
  }

  Future<void> _confirm() async {
    final password = _fields.map((f) => f.text).join();
    if (password.length != 6) {
      showCenteredNotification(context,
          const SnackBar(content: Text('كلمة المرور يجب أن تكون 6 أرقام')));
      return;
    }
    setState(() => _saving = true);
    final ok = await widget.controller.toggleLock(password: password);
    if (!mounted) return;
    if (ok) {
      Navigator.pop(context, true);
    } else {
      setState(() => _saving = false);
      showCenteredNotification(
        context,
        SnackBar(
          content: Text(RoomToolsApi.lastLockError.isNotEmpty
              ? 'فشل القفل: ${RoomToolsApi.lastLockError}'
              : 'تعذر قفل الغرفة، حاول مرة أخرى'),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.center,
          children: [
            const Align(
              alignment: AlignmentDirectional.centerStart,
              child: Text('هل تريد قفل الغرفة؟',
                  style: TextStyle(
                      color: Color(0xFF14110A),
                      fontSize: 16,
                      fontWeight: FontWeight.bold)),
            ),
            const SizedBox(height: 12),
            Divider(color: Colors.grey.withValues(alpha: 0.1)),
            const SizedBox(height: 24),
            const RoomToolIcon('lock', size: 64, tint: _gold),
            const SizedBox(height: 24),
            Text('أدخل الرقم السري',
                style: TextStyle(
                    color: const Color(0xFF14110A).withValues(alpha: 0.5),
                    fontSize: 14)),
            const SizedBox(height: 24),
            Row(
              textDirection: TextDirection.ltr,
              mainAxisAlignment: MainAxisAlignment.spaceEvenly,
              children: List.generate(
                6,
                (index) => SizedBox(
                  width: 42,
                  height: 52,
                  child: TextField(
                    controller: _fields[index],
                    focusNode: _focus[index],
                    autofocus: index == 0,
                    keyboardType: TextInputType.number,
                    textAlign: TextAlign.center,
                    maxLength: 1,
                    inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                    style: const TextStyle(
                        color: Color(0xFF14110A),
                        fontSize: 20,
                        fontWeight: FontWeight.w700),
                    decoration: InputDecoration(
                      counterText: '',
                      contentPadding: EdgeInsets.zero,
                      filled: true,
                      fillColor: const Color(0xFFF7F7F7),
                      enabledBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(9),
                        borderSide: const BorderSide(color: Color(0xFFE3E3E3)),
                      ),
                      focusedBorder: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(9),
                        borderSide: const BorderSide(color: _gold, width: 1.6),
                      ),
                    ),
                    onChanged: (value) {
                      if (value.isNotEmpty && index < 5)
                        _focus[index + 1].requestFocus();
                      if (value.isEmpty && index > 0)
                        _focus[index - 1].requestFocus();
                    },
                  ),
                ),
              ),
            ),
            const SizedBox(height: 32),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    onPressed:
                        _saving ? null : () => Navigator.pop(context, false),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: const Color(0xFF14110A),
                      side: const BorderSide(color: Colors.grey),
                      minimumSize: const Size(0, 50),
                      shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12)),
                    ),
                    child: const Text('إلغاء'),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: ElevatedButton(
                    onPressed: _saving ? null : _confirm,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: _gold,
                      foregroundColor: Colors.white,
                      elevation: 0,
                      minimumSize: const Size(0, 50),
                      shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(12)),
                    ),
                    child: Text(_saving ? 'جارٍ الحفظ...' : 'تأكيد'),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// TGParty effects sheet (room_effect_dailog.dart): 45% of the screen,
/// surface black, three switches with a small explanation under each.
Future<void> _showEffectsSheet(
    BuildContext context, RoomEffectsActions effects) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => Directionality(
      textDirection: TextDirection.rtl,
      child: _EffectsSheet(effects: effects),
    ),
  );
}

class _EffectsSheet extends StatefulWidget {
  final RoomEffectsActions effects;
  const _EffectsSheet({required this.effects});

  @override
  State<_EffectsSheet> createState() => _EffectsSheetState();
}

class _EffectsSheetState extends State<_EffectsSheet> {
  late final Map<String, bool> _values = {
    'gifts': widget.effects.showGifts,
    'entries': widget.effects.showEntries,
    'banners': widget.effects.showBanners,
  };
  final Set<String> _busy = {};

  Future<void> _toggle(String key, bool value) async {
    if (_busy.contains(key)) return;
    setState(() {
      _busy.add(key);
      _values[key] = value;
    });
    var ok = false;
    try {
      ok = await widget.effects.onToggle(key, value);
    } catch (_) {
      ok = false;
    }
    if (!mounted) return;
    setState(() {
      _busy.remove(key);
      if (!ok) _values[key] = !value;
    });
    if (!ok) {
      showCenteredNotification(
          context, const SnackBar(content: Text('تعذر تغيير التأثيرات')));
    }
  }

  Widget _row(String key, String title, String description, {String? alert}) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 20),
          child: Row(
            children: [
              Text(title,
                  style: const TextStyle(color: Colors.white, fontSize: 14)),
              const Spacer(),
              Transform.scale(
                scaleY: 0.9,
                child: Switch(
                  value: _values[key] ?? false,
                  onChanged: (value) => _toggle(key, value),
                ),
              ),
            ],
          ),
        ),
        Container(
          width: double.infinity,
          padding: const EdgeInsets.fromLTRB(15, 10, 15, 30),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(description,
                  style: TextStyle(
                      color: Colors.white.withValues(alpha: 0.6),
                      fontSize: 10)),
              if (alert != null) ...[
                const SizedBox(height: 4),
                Text(alert,
                    style: const TextStyle(
                        color: Color(0xFFFF3B30), fontSize: 10)),
              ],
            ],
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: MediaQuery.sizeOf(context).height * 0.45,
      width: double.infinity,
      decoration: const BoxDecoration(
        color: _surface,
        borderRadius: BorderRadius.vertical(top: Radius.circular(14)),
      ),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const SizedBox(height: 12),
            _row('gifts', 'حجب تأثيرات الهدايا',
                'عند الإيقاف لن تظهر تأثيرات الهدايا المتحركة في الغرفة.'),
            _row('entries', 'الدخولات',
                'عند الإيقاف لن تظهر بانرات دخول الأعضاء إلى الغرفة.'),
            _row(
              'banners',
              'البانرات',
              'عند الإيقاف لن تظهر بانرات الإعلانات أعلى الغرفة.',
              alert: 'قد تفوتك إعلانات مهمة عند إيقاف البانرات.',
            ),
          ],
        ),
      ),
    );
  }
}
