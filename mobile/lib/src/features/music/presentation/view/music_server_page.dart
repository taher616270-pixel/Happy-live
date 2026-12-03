import 'package:general/src/features/music/music_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/entities/music_url.dart';
import 'package:general/src/features/music/presentation/bloc/music_room_bloc.dart';
import 'package:general/src/features/room/presentation/room_controller.dart';
import 'package:general/src/features/music/presentation/server_bloc/delete_song/delete_song_bloc.dart';
import 'package:general/src/features/music/presentation/server_bloc/upload_song/upload_song_bloc.dart';
import 'package:general/src/features/music/music_object_param.dart';

/// Server-backed music picker for the AUDIO room. Mirrors the `room_live`
/// upload flow: the owner/admin uploads a song to storage and plays it; the
/// full URL is then broadcast so every user in the room hears the same track.
///
/// Only the user who starts the music (the DJ) can control it. While another
/// user is the DJ, this page is view-only.
class MusicServerPage extends StatefulWidget {
  const MusicServerPage({super.key});

  @override
  State<MusicServerPage> createState() => _MusicServerPageState();
}

class _MusicServerPageState extends State<MusicServerPage>
    with SingleTickerProviderStateMixin {
  late final TabController _tabController;
  final UploadSongBloc _uploadBloc = di<UploadSongBloc>();

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this);
    _uploadBloc.add(const GetMyMusicEvent());
    _uploadBloc.add(const GetMusicEvent());
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  MusicObjectParam _toParam(MusicUrlEntity song) => MusicObjectParam(
        uri: EndPoints.getImage(song.url),
        name: song.name,
        artist: '',
        id: song.id,
        duration: 0,
      );

  void _playSong(MusicUrlEntity song, List<MusicUrlEntity> queue) {
    final url = EndPoints.getImage(song.url);
    final musicBloc = di<MusicRoomBloc>();

    // If this exact song is already playing and I'm the DJ, toggle pause/resume.
    if (musicBloc.state.songUrl == url && musicBloc.state.isSongPlaying) {
      musicBloc.add(const ControlPlayingMusicRoomEvent());
      return;
    }

    musicBloc.add(
      AddServerMusicRoomEvent(
        song: _toParam(song),
        // Hand over the whole visible list so the player's next/previous
        // buttons can move through it instead of being stuck on one song.
        playlist: queue.map(_toParam).toList(),
      ),
    );
    Navigator.of(context).maybePop();
  }

  void _confirmDelete(MusicUrlEntity song) {
    AppDialog.open(context: context, builder: (_) => AppDialog.animated(
        titleColor: PinnedColors.textPrimary,
        color: PinnedColors.gold,
        title: MusicStrings.removeSong,
        child: TextWidget(MusicStrings.areYouSureDeleteMusic,
            style: context.bodyMedium.colorExt(PinnedColors.textPrimary)),
        onTap: () {
          di<DeleteSongBloc>().add(DeleteSongEvent(songId: song.id));
          context.popRoute();
        },
      ));
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: AppScaffold(
        appBar: AppBarWidget(
          title: MusicStrings.music.tr(),
          actions: [
            // Upload is available to whoever may start/control the session.
            if (canStartMusic() || canControlMusic())
              IconButton(
                tooltip: MusicStrings.addMusic.tr(),
                onPressed: () => _uploadBloc.add(PickSongEvent(context)),
                icon: Icon(Icons.upload_file, size: 26.sp),
              ),
          ],
        ),
        body: BlocConsumer<UploadSongBloc, UploadSongState>(
          bloc: _uploadBloc,
          listenWhen: (prev, curr) => prev.requestState != curr.requestState,
          listener: (context, state) {
            if (state.requestState.isError && (state.message ?? '').isNotEmpty) {
              AppToast.error(context, state.message ?? '');
            }
          },
          builder: (context, state) {
            return Column(
              children: [
                AppTabBar(controller: _tabController, activeColor: PinnedColors.gold, inactiveColor: ColorManager.textPrimary, tabs: [
                    Tab(text: MusicStrings.myMusic.tr()),
                    Tab(text: MusicStrings.musicList.tr()),
                  ]),
                Expanded(
                  child: AppTabPages(controller: _tabController, children: [
                      _MusicList(
                        songs: state.myMusicListData,
                        reqState: state.myMusicListRequestState,
                        onPlay: (song) =>
                            _playSong(song, state.myMusicListData),
                        onDelete: _confirmDelete,
                        showDelete: true,
                      ),
                      _MusicList(
                        songs: state.musicListData,
                        reqState: state.musicListRequestState,
                        onPlay: (song) => _playSong(song, state.musicListData),
                        onDelete: _confirmDelete,
                        showDelete: false,
                      ),
                    ]),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}

class _MusicList extends StatelessWidget {
  const _MusicList({
    required this.songs,
    required this.reqState,
    required this.onPlay,
    required this.onDelete,
    required this.showDelete,
  });

  final List<MusicUrlEntity> songs;
  final RequestState reqState;
  final void Function(MusicUrlEntity) onPlay;
  final void Function(MusicUrlEntity) onDelete;
  final bool showDelete;

  @override
  Widget build(BuildContext context) {
    final anotherDjActive = RoomData.instance.musicControllerUserId != null &&
        !canControlMusic();

    return AppAsyncView(
      accentColor: PinnedColors.gold,
      reqState: reqState,
      title: MusicStrings.noMusic,
      subTitle: MusicStrings.clickToAddMusic,
      child: Column(
        children: [
          if (anotherDjActive)
            Container(
              width: double.infinity,
              color: PinnedColors.gold.withValues(alpha: 0.1),
              padding: context.paddingSymmetric(horizontal: 12, vertical: 8),
              child: TextWidget(
                MusicStrings.otherUserIsPlayingMusic.tr(),
                style: context.bodySmall.colorExt(PinnedColors.gold),
                textAlign: TextAlign.center,
              ),
            ),
          Expanded(
            // Rebuild items when playback state changes so the play/pause
            // icon and the DJ-gating stay in sync.
            child: BlocBuilder<MusicRoomBloc, MusicRoomStates>(
              bloc: di<MusicRoomBloc>(),
              buildWhen: (prev, curr) =>
                  prev.isSongPlaying != curr.isSongPlaying ||
                  prev.songUrl != curr.songUrl,
              builder: (context, musicState) {
                final canInteract = canStartMusic() || canControlMusic();
                return ListView.builder(
                  padding:
                      context.paddingSymmetric(horizontal: 12, vertical: 8),
                  itemCount: songs.length,
                  itemBuilder: (context, index) {
                    final song = songs[index];
                    final url = EndPoints.getImage(song.url);
                    final isThisPlaying =
                        musicState.songUrl == url && musicState.isSongPlaying;
                    return _MusicItem(
                      name: song.name,
                      isPlaying: isThisPlaying,
                      canInteract: canInteract,
                      showDelete: showDelete && canInteract,
                      onPlay: () => onPlay(song),
                      onDelete: () => onDelete(song),
                    );
                  },
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

class _MusicItem extends StatelessWidget {
  const _MusicItem({
    required this.name,
    required this.isPlaying,
    required this.canInteract,
    required this.showDelete,
    required this.onPlay,
    required this.onDelete,
  });

  final String name;
  final bool isPlaying;
  final bool canInteract;
  final bool showDelete;
  final VoidCallback onPlay;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: context.paddingSymmetric(horizontal: 10, vertical: 5),
      margin: context.paddingOnly(bottom: 12),
      decoration: BoxDecoration(
        color: ColorManager.lightGray,
        borderRadius: 10.radius,
      ),
      child: Row(
        children: [
          Expanded(
            child: TextWidget(
              name,
              style: context.bodyMedium.bold.colorExt(ColorManager.textPrimary),
              maxLines: 2,
            ),
          ),
          IconButton(
            onPressed: canInteract ? onPlay : null,
            icon: Icon(
              isPlaying
                  ? Icons.pause_circle_outline
                  : Icons.play_circle_outline,
              size: 30.sp,
              color: canInteract
                  ? PinnedColors.gold
                  : ColorManager.greyTextColor,
            ),
          ),
          if (showDelete)
            IconButton(
              onPressed: onDelete,
              icon: Icon(Icons.delete,
                  color: ColorManager.redAccount, size: 24.sp),
            ),
        ],
      ),
    );
  }
}
