import 'dart:async';
import 'dart:convert';

import 'package:audioplayers/audioplayers.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';

/// Music 1.0.21 (addon-music) كما في ملف الحزمة: زر «الموسيقى» في
/// ورقة أدوات الغرفة للمالك أو مشرف بصلاحية music، مشغّل عائم فوق
/// الغرفة بأيقونة ui_music_icon.svga قابل للسحب، حوار مشغّل بخلفية
/// backgroun_music_dialog.webp واسم الأغنية أبيض، وصفحة بتبويبين
/// «موسيقاي» ثم «قائمة الموسيقى». المزامنة برسائل musicSync و
/// playMusicForOneUser وdestroyMusic. «موسيقى الجهاز» Native
/// (on_audio_query) لا تعمل على الويب ولا يُخترع بديلها؛ الرفع هنا
/// من منتقي ملفات المتصفح إلى تخزين المشروع ثم music/create.
enum MusicAction { play, resume, pause, repeat, kill, volume, seekTo, playerExit }

class MusicSong {
  const MusicSong({required this.id, required this.name, required this.url, this.image});
  final int id;
  final String name;
  final String url;
  final String? image;
  factory MusicSong.fromJson(Map<String, dynamic> j) => MusicSong(
        id: (j['id'] as num?)?.toInt() ?? 0,
        name: (j['name'] ?? '').toString(),
        url: (j['url'] ?? '').toString(),
        image: j['image']?.toString(),
      );
}

typedef MusicBroadcast = void Function(Map<String, dynamic> payload);

class MusicRoomController extends ChangeNotifier {
  MusicRoomController({required this.myUserId, required this.broadcast});
  String myUserId;
  final MusicBroadcast broadcast;
  final AudioPlayer _player = AudioPlayer();

  List<MusicSong> playlist = const [];
  int nowPlaying = -1;
  String songUrl = '';
  String songName = '';
  String controllerId = '';
  double volume = 50;
  bool repeatMusic = false;
  bool isPlaying = false;
  Duration position = Duration.zero;
  Duration duration = Duration.zero;
  bool _disposed = false;
  StreamSubscription<Duration>? _posSub;
  StreamSubscription<Duration>? _durSub;
  StreamSubscription<void>? _doneSub;

  bool get isDj => controllerId.isNotEmpty && controllerId == myUserId;
  bool get hasSong => songUrl.isNotEmpty;

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    final cached = prefs.get('music_volume');
    if (cached is num) volume = cached.toDouble().clamp(0, 100);
    await _player.setVolume(volume / 100);
    _posSub = _player.onPositionChanged.listen((p) {
      position = p;
      _notify();
    });
    _durSub = _player.onDurationChanged.listen((d) {
      duration = d;
      _notify();
    });
    _doneSub = _player.onPlayerComplete.listen((_) {
      isPlaying = false;
      _notify();
      if (!isDj) return; // receivers never auto-advance
      if (repeatMusic) {
        unawaited(_playAt(nowPlaying, broadcastIt: true));
      } else {
        unawaited(next());
      }
    });
  }

  Map<String, dynamic> buildSyncPayload(MusicAction action) => {
        'type': 'musicSync',
        'message': 'musicSync',
        'sub_action': 'MusicAction.${action.name}',
        'song_url': songUrl,
        'song_name': songName,
        'volume': volume,
        'position': position.inMilliseconds,
        'now_playing': nowPlaying,
        'controller_id': myUserId,
      };

  void _sync(MusicAction action) => broadcast(buildSyncPayload(action));

  Future<void> playSong(MusicSong song, List<MusicSong> queue) async {
    playlist = queue;
    nowPlaying = queue.indexWhere((s) => s.id == song.id);
    if (nowPlaying < 0) {
      playlist = [song];
      nowPlaying = 0;
    }
    controllerId = myUserId;
    await _playAt(nowPlaying, broadcastIt: true);
  }

  Future<void> _playAt(int index, {required bool broadcastIt}) async {
    if (index < 0 || index >= playlist.length) return;
    nowPlaying = index;
    songUrl = playlist[index].url;
    songName = playlist[index].name;
    position = Duration.zero;
    await _player.stop();
    await _player.play(UrlSource(songUrl), volume: volume / 100);
    isPlaying = true;
    _notify();
    if (broadcastIt) _sync(MusicAction.play);
  }

  Future<void> togglePlay() async {
    if (!hasSong) return;
    if (isPlaying) {
      await _player.pause();
      isPlaying = false;
      _notify();
      if (isDj) _sync(MusicAction.pause);
    } else {
      await _player.resume();
      isPlaying = true;
      _notify();
      if (isDj) _sync(MusicAction.resume);
    }
  }

  Future<void> next() async {
    if (!isDj || playlist.isEmpty) return;
    await _playAt((nowPlaying + 1) % playlist.length, broadcastIt: true);
  }

  Future<void> previous() async {
    if (!isDj || playlist.isEmpty) return;
    await _playAt(
        (nowPlaying - 1 + playlist.length) % playlist.length,
        broadcastIt: true);
  }

  Future<void> seek(Duration target) async {
    await _player.seek(target);
    position = target;
    _notify();
    if (isDj) _sync(MusicAction.seekTo);
  }

  Future<void> setVolume(double value) async {
    volume = value.clamp(0, 100);
    await _player.setVolume(volume / 100);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setDouble('music_volume', volume);
    _notify();
    if (isDj) _sync(MusicAction.volume);
  }

  void toggleRepeat() {
    repeatMusic = !repeatMusic;
    _notify();
    if (isDj) _sync(MusicAction.repeat);
  }

  /// destroyMusic / leaving the room for good: stop now, clear the DJ.
  Future<void> destroy({bool broadcastIt = false}) async {
    if (broadcastIt && isDj) {
      broadcast({'type': 'destroyMusic', 'message': 'destroyMusic'});
    }
    await _player.stop();
    isPlaying = false;
    songUrl = '';
    songName = '';
    controllerId = '';
    nowPlaying = -1;
    position = Duration.zero;
    _notify();
  }

  /// A remote DJ's musicSync / playMusicForOneUser / destroyMusic.
  Future<void> applyRemote(Map<String, dynamic> message) async {
    final type = (message['type'] ?? message['message'] ?? '').toString();
    if (type == 'destroyMusic') {
      await destroy();
      return;
    }
    final remoteController = (message['controller_id'] ?? '').toString();
    if (remoteController.isEmpty || remoteController == myUserId) return;
    var action = MusicAction.play;
    final sub = (message['sub_action'] ?? '').toString();
    for (final a in MusicAction.values) {
      if (sub == 'MusicAction.${a.name}' || sub == a.name) action = a;
    }
    if (type == 'playMusicForOneUser') action = MusicAction.play;
    controllerId = remoteController;
    final remoteVolume = (message['volume'] as num?)?.toDouble();
    if (remoteVolume != null && action != MusicAction.volume) {
      // The DJ's volume is theirs; keep the listener's own level.
    }
    switch (action) {
      case MusicAction.play:
        final url = (message['song_url'] ?? '').toString();
        if (url.isEmpty) return;
        songUrl = url;
        songName = (message['song_name'] ?? '').toString();
        nowPlaying = (message['now_playing'] as num?)?.toInt() ?? 0;
        await _player.stop();
        await _player.play(UrlSource(url), volume: volume / 100);
        final posMs = (message['position'] as num?)?.toInt() ?? 0;
        if (posMs > 0) await _player.seek(Duration(milliseconds: posMs));
        isPlaying = true;
      case MusicAction.resume:
        await _player.resume();
        isPlaying = true;
      case MusicAction.pause:
        await _player.pause();
        isPlaying = false;
      case MusicAction.seekTo:
        final posMs = (message['position'] as num?)?.toInt() ?? 0;
        await _player.seek(Duration(milliseconds: posMs));
        position = Duration(milliseconds: posMs);
      case MusicAction.repeat:
        repeatMusic = !repeatMusic;
      case MusicAction.volume:
        break;
      case MusicAction.kill:
      case MusicAction.playerExit:
        await destroy();
        return;
    }
    _notify();
  }

  @override
  void dispose() {
    _disposed = true;
    _posSub?.cancel();
    _durSub?.cancel();
    _doneSub?.cancel();
    unawaited(_player.stop());
    unawaited(_player.dispose());
    super.dispose();
  }
}

String _fmt(Duration d) {
  final m = d.inMinutes.toString().padLeft(2, '0');
  final s = (d.inSeconds % 60).toString().padLeft(2, '0');
  return '$m:$s';
}

/// Floating player over the room (roomOverlays, order 50): draggable,
/// the package's animated ui_music_icon.svga; tap opens the dialog.
class MusicFloatingPlayer extends StatefulWidget {
  const MusicFloatingPlayer({super.key, required this.controller});
  final MusicRoomController controller;
  @override
  State<MusicFloatingPlayer> createState() => _MusicFloatingPlayerState();
}

class _MusicFloatingPlayerState extends State<MusicFloatingPlayer> {
  Offset _offset = const Offset(16, 180);

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: widget.controller,
      builder: (context, _) {
        if (!widget.controller.hasSong) return const SizedBox.shrink();
        return Positioned(
          left: _offset.dx,
          top: _offset.dy,
          child: GestureDetector(
            onPanUpdate: (d) => setState(() => _offset += d.delta),
            onTap: () => showMusicPlayerDialog(context, widget.controller),
            child: SizedBox(
              width: 56,
              height: 56,
              child: SVGAEasyPlayer(
                key: ValueKey('music-float-${widget.controller.songUrl}'),
                assetsName: 'assets/music/ui_music_icon.svga',
                fit: BoxFit.contain,
                loops: widget.controller.isPlaying,
                volume: 0,
                muted: true,
              ),
            ),
          ),
        );
      },
    );
  }
}

/// Player dialog: backgroun_music_dialog.webp background, song name in
/// white (1.0.21), controls only for the DJ; a listener sees
/// «مستخدم آخر يشغّل الموسيقى» for transport it may not drive.
Future<void> showMusicPlayerDialog(
    BuildContext context, MusicRoomController controller) {
  return showDialog<void>(
    context: context,
    builder: (_) => Directionality(
      textDirection: TextDirection.rtl,
      child: AnimatedBuilder(
        animation: controller,
        builder: (context, _) => AlertDialog(
          contentPadding: EdgeInsets.zero,
          backgroundColor: Colors.transparent,
          content: Container(
            width: 320,
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(24),
              image: const DecorationImage(
                image: AssetImage('assets/music/backgroun_music_dialog.webp'),
                fit: BoxFit.cover,
              ),
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Image.asset('assets/music/icon_music.png', width: 64, height: 64),
                const SizedBox(height: 12),
                Text(
                  controller.songName.isEmpty ? 'الموسيقى' : controller.songName,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                      color: Colors.white,
                      fontSize: 17,
                      fontWeight: FontWeight.w800),
                ),
                if (!controller.isDj) ...[
                  const SizedBox(height: 6),
                  const Text('مستخدم آخر يشغّل الموسيقى',
                      style: TextStyle(color: Colors.white70, fontSize: 12)),
                ],
                const SizedBox(height: 8),
                Slider(
                  value: controller.duration.inMilliseconds == 0
                      ? 0
                      : (controller.position.inMilliseconds /
                              controller.duration.inMilliseconds)
                          .clamp(0.0, 1.0),
                  onChanged: controller.isDj
                      ? (v) => controller.seek(Duration(
                          milliseconds:
                              (v * controller.duration.inMilliseconds).round()))
                      : null,
                ),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(_fmt(controller.position),
                        style: const TextStyle(color: Colors.white70)),
                    Text(_fmt(controller.duration),
                        style: const TextStyle(color: Colors.white70)),
                  ],
                ),
                Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    IconButton(
                      onPressed: controller.isDj ? controller.previous : null,
                      icon: const Icon(Icons.skip_next_rounded,
                          color: Colors.white, size: 30),
                    ),
                    IconButton(
                      onPressed: controller.togglePlay,
                      icon: Icon(
                        controller.isPlaying
                            ? Icons.pause_circle_filled_rounded
                            : Icons.play_circle_filled_rounded,
                        color: Colors.white,
                        size: 52,
                      ),
                    ),
                    IconButton(
                      onPressed: controller.isDj ? controller.next : null,
                      icon: const Icon(Icons.skip_previous_rounded,
                          color: Colors.white, size: 30),
                    ),
                    IconButton(
                      onPressed: controller.isDj ? controller.toggleRepeat : null,
                      icon: Icon(Icons.repeat_rounded,
                          color: controller.repeatMusic
                              ? HL.c(0xFFD6B65F)
                              : Colors.white70),
                    ),
                  ],
                ),
                Row(
                  children: [
                    const Icon(Icons.volume_down_rounded, color: Colors.white70),
                    Expanded(
                      child: Slider(
                        value: controller.volume,
                        max: 100,
                        onChanged: controller.setVolume,
                      ),
                    ),
                    const Icon(Icons.volume_up_rounded, color: Colors.white70),
                  ],
                ),
                if (controller.isDj)
                  TextButton(
                    onPressed: () async {
                      await controller.destroy(broadcastIt: true);
                      if (context.mounted) Navigator.of(context).maybePop();
                    },
                    child: const Text('حذف الأغنية',
                        style: TextStyle(color: Colors.white)),
                  ),
              ],
            ),
          ),
        ),
      ),
    ),
  );
}

/// MusicServerPage: «موسيقاي» then «قائمة الموسيقى», upload with
/// «إضافة موسيقى», delete with the package confirmation, empty state
/// «قائمة التشغيل فارغة» with no_data.png.
class MusicServerPage extends StatefulWidget {
  const MusicServerPage({
    super.key,
    required this.apiBase,
    required this.accessToken,
    required this.controller,
  });
  final String apiBase;
  final String accessToken;
  final MusicRoomController controller;

  @override
  State<MusicServerPage> createState() => _MusicServerPageState();
}

class _MusicServerPageState extends State<MusicServerPage>
    with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: 2, vsync: this);
  List<MusicSong> _mine = const [];
  List<MusicSong> _all = const [];
  bool _loading = true;
  bool _uploading = false;

  Map<String, String> get _headers =>
      {'Authorization': 'Bearer ${widget.accessToken}'};

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  Future<List<MusicSong>> _fetch(String path) async {
    final r = await http
        .get(Uri.parse('${widget.apiBase}$path'), headers: _headers)
        .timeout(const Duration(seconds: 15));
    final d = jsonDecode(r.body);
    final data = d is Map ? d['data'] : null;
    if (r.statusCode != 200 || data is! List) return const [];
    return [
      for (final e in data)
        if (e is Map) MusicSong.fromJson(Map<String, dynamic>.from(e))
    ];
  }

  Future<void> _load() async {
    try {
      final results = await Future.wait([_fetch('/music/user'), _fetch('/music/all')]);
      _mine = results[0];
      _all = results[1];
    } catch (_) {}
    if (mounted) setState(() => _loading = false);
  }

  Future<void> _upload() async {
    if (_uploading) return;
    final picked = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['mp3', 'wav', 'm4a', 'aac', 'ogg'],
      withData: true,
      allowMultiple: false,
    );
    final file = picked?.files.firstOrNull;
    if (file == null || file.bytes == null) return;
    setState(() => _uploading = true);
    try {
      final authResponse = await http
          .get(Uri.parse('${widget.apiBase}/imagekit/auth'), headers: _headers)
          .timeout(const Duration(seconds: 10));
      final authData = jsonDecode(authResponse.body);
      if (authResponse.statusCode != 200 || authData is! Map ||
          authData['token'] == null || authData['signature'] == null ||
          authData['expire'] == null || authData['publicKey'] == null) {
        throw Exception('تعذر تجهيز رفع الموسيقى');
      }
      final upload = http.MultipartRequest(
          'POST', Uri.parse('https://upload.imagekit.io/api/v1/files/upload'));
      upload.fields.addAll({
        'fileName': file.name,
        'folder': '/happy-live/music',
        'useUniqueFileName': 'true',
        'publicKey': authData['publicKey'].toString(),
        'token': authData['token'].toString(),
        'expire': authData['expire'].toString(),
        'signature': authData['signature'].toString(),
      });
      upload.files.add(
          http.MultipartFile.fromBytes('file', file.bytes!, filename: file.name));
      final streamed = await upload.send().timeout(const Duration(seconds: 120));
      final response = await http.Response.fromStream(streamed);
      final data = jsonDecode(response.body);
      final url = data is Map ? (data['url'] ?? '').toString() : '';
      if (response.statusCode != 200 || !url.startsWith('https://')) {
        throw Exception('فشل رفع الموسيقى');
      }
      final created = await http
          .post(Uri.parse('${widget.apiBase}/music/create'),
              headers: {..._headers, 'Content-Type': 'application/json'},
              body: jsonEncode({'url': url, 'name': file.name}))
          .timeout(const Duration(seconds: 15));
      if (created.statusCode != 200 && created.statusCode != 201) {
        final d = jsonDecode(created.body);
        throw Exception(d is Map ? (d['message'] ?? 'فشل إضافة الموسيقى') : 'فشل إضافة الموسيقى');
      }
      await _load();
    } catch (error) {
      if (mounted) {
        showCenteredNotification(context,
            SnackBar(content: Text(error.toString().replaceFirst('Exception: ', ''))));
      }
    }
    if (mounted) setState(() => _uploading = false);
  }

  void _confirmDelete(MusicSong song) {
    showDialog<void>(
      context: context,
      builder: (dialogContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: AlertDialog(
          title: const Text('حذف الأغنية'),
          content: const Text('هل أنت متأكد أنك تريد حذف هذا العنصر؟'),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(dialogContext).pop(),
              child: const Text('إلغاء'),
            ),
            TextButton(
              onPressed: () async {
                Navigator.of(dialogContext).pop();
                try {
                  await http
                      .delete(Uri.parse('${widget.apiBase}/music/${song.id}/user'),
                          headers: _headers)
                      .timeout(const Duration(seconds: 12));
                  await _load();
                } catch (_) {}
              },
              child: const Text('حذف الأغنية'),
            ),
          ],
        ),
      ),
    );
  }

  Widget _list(List<MusicSong> songs, {required bool mine}) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (songs.isEmpty) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Image.asset('assets/music/no_data.png', width: 120, height: 120),
            const SizedBox(height: 12),
            Text('قائمة التشغيل فارغة',
                style: TextStyle(color: HL.textSecondary, fontSize: 15)),
            const SizedBox(height: 6),
            Text('انقر لإضافة موسيقى',
                style: TextStyle(color: HL.faint, fontSize: 13)),
          ],
        ),
      );
    }
    return ListView.separated(
      padding: const EdgeInsets.all(16),
      itemCount: songs.length,
      separatorBuilder: (_, __) => const SizedBox(height: 10),
      itemBuilder: (context, i) {
        final song = songs[i];
        final playing = widget.controller.songUrl == song.url &&
            widget.controller.isPlaying;
        return ListTile(
          tileColor: HL.card,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          leading: Image.asset('assets/music/icon_music.png', width: 40, height: 40),
          title: Text(song.name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(color: HL.text, fontWeight: FontWeight.w700)),
          subtitle: Text('الفنان', style: TextStyle(color: HL.faint)),
          trailing: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              IconButton(
                icon: Icon(
                    playing ? Icons.pause_rounded : Icons.play_arrow_rounded,
                    color: HL.primary),
                onPressed: () async {
                  if (playing && widget.controller.isDj) {
                    await widget.controller.togglePlay();
                  } else {
                    await widget.controller.playSong(song, songs);
                  }
                  if (context.mounted) Navigator.of(context).maybePop();
                },
              ),
              if (mine)
                IconButton(
                  icon: Icon(Icons.delete_outline_rounded, color: HL.faint),
                  onPressed: () => _confirmDelete(song),
                ),
            ],
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(
          backgroundColor: HL.background,
          foregroundColor: HL.text,
          elevation: 0,
          title: const Text('الموسيقى'),
          actions: [
            IconButton(
              tooltip: 'إضافة موسيقى',
              onPressed: _uploading ? null : _upload,
              icon: _uploading
                  ? const SizedBox(
                      width: 22, height: 22, child: CircularProgressIndicator())
                  : const Icon(Icons.upload_file, size: 26),
            ),
          ],
          bottom: TabBar(
            controller: _tabs,
            labelColor: HL.primary,
            unselectedLabelColor: HL.textSecondary,
            tabs: const [Tab(text: 'موسيقاي'), Tab(text: 'قائمة الموسيقى')],
          ),
        ),
        body: TabBarView(
          controller: _tabs,
          children: [_list(_mine, mine: true), _list(_all, mine: false)],
        ),
      ),
    );
  }
}
