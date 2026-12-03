import 'package:general/src/features/music/music_routes.dart';
import 'package:general/src/features/music/music_strings.dart';
import 'package:general/src/features/music/presentation/bloc/music_room_bloc.dart';
import 'package:general/src/core/utils/permission_request.dart';
import 'package:general/src/core/index.dart';
import 'package:on_audio_query_forked/on_audio_query.dart';

part 'widgets/custom_item_widget.dart';

class MusicPage extends StatefulWidget {
  final String ownerId;

  static bool isOpenDialog = false;
  static bool isOpenMusicPage = false;
  const MusicPage({super.key, required this.ownerId});

  @override
  State<MusicPage> createState() => _MusicPageState();
}

class _MusicPageState extends State<MusicPage> {
  final OnAudioQuery _audioQuery = OnAudioQuery();

  Future<void> getPermission() async {
    await PermissionRequest.ask(Permission.audio);
  }

  @override
  void initState() {
    super.initState();
    MusicPage.isOpenDialog = true;
    getPermission();
    di<MusicRoomBloc>().add(const GetMusicRoomListEvent());
  }

  @override
  dispose() {
    super.dispose();
    MusicPage.isOpenDialog = false;
  }

  @override
  Widget build(BuildContext context) {
    return MediaQuery(
      data: MediaQueryData.fromView(View.of(context)),
      child: AppScaffold(
        appBar: AppBarWidget(
          title: MusicStrings.localMusic.tr(),
          actions: [
            IconButton(
              onPressed: () {
                Navigator.pushNamed(context, MusicRoutes.musicList);
              },
              icon: Icon(
                Icons.add,
                size: 26.sp,
              ),
            ),
          ],
        ),
        body: BlocBuilder<MusicRoomBloc, MusicRoomStates>(
          bloc: di<MusicRoomBloc>(),
          buildWhen: (prev, curr) =>
              prev.musicesInRoom != curr.musicesInRoom ||
              prev.isSongPlaying != curr.isSongPlaying ||
              prev.nowPlaying != curr.nowPlaying,
          builder: (context, state) {
            if (state.musicesInRoom.isEmpty) {
              return Center(
                child: AppEmptyState(
                  accentColor: PinnedColors.gold,
                  title: MusicStrings.noMusic.tr(),
                  titleStyle: context.bodyLarge.w500
                      .colorExt(ColorManager.textPrimary)
                      .size(18),
                  message: "",
                  actionLabel: MusicStrings.addMusic.tr(),
                  onAction: () {
                    Navigator.pushNamed(context, MusicRoutes.musicList);
                  },
                ),
              );
            }

            return ListView.builder(
              padding: context.paddingSymmetric(horizontal: 12, vertical: 8),
              itemCount: state.musicesInRoom.length,
              itemBuilder: (context, index) {
                final music = state.musicesInRoom[index];
                return CustomItemWidget(
                  id: music.id,
                  index: index,
                  musicName: music.name,
                  artistName: music.artist,
                  audioQuery: _audioQuery,
                  onLongPress: true,
                );
              },
            );
          },
        ),
      ),
    );
  }
}
