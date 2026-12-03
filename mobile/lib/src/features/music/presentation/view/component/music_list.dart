import 'package:general/src/features/music/music_strings.dart';
import 'package:general/src/features/music/music_assets.dart';
import 'package:blurrycontainer/blurrycontainer.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/music/presentation/bloc/music_room_bloc.dart';
import 'package:general/src/features/music/presentation/view/music_page.dart';
import 'package:on_audio_query_forked/on_audio_query.dart';

part 'check_permission.dart';

class MusicListWidget extends StatefulWidget {
  const MusicListWidget({super.key});

  @override
  State<MusicListWidget> createState() => _MusicListWidget();
}

class _MusicListWidget extends State<MusicListWidget> {
  late Map<String, dynamic> mapChachedMusic;
  final OnAudioQuery _audioQuery = OnAudioQuery();
  bool _hasPermission = false;

  @override
  void initState() {
    super.initState();
    MusicPage.isOpenMusicPage = true;
    indexMusic = di<MusicRoomBloc>().state.nowPlaying;
    LogConfig logConfig = LogConfig(logType: LogType.DEBUG);
    _audioQuery.setLogConfig(logConfig);
    checkAndRequestPermissions();
  }

  @override
  dispose() {
    super.dispose();
    MusicPage.isOpenMusicPage = false;
  }

  checkAndRequestPermissions({bool retry = false}) async {
    _hasPermission = await _audioQuery.checkAndRequest(
      retryRequest: retry,
    );
    _hasPermission ? setState(() {}) : null;
  }

  int indexMusic = 0;
  @override
  Widget build(BuildContext context) {
    return BlocBuilder<MusicRoomBloc, MusicRoomStates>(
      bloc: di<MusicRoomBloc>(),
      buildWhen: (prev, curr) => prev != curr,
      builder: (context, state) {
        return MediaQuery(
          data: MediaQueryData.fromView(View.of(context)),
          child: AppScaffold(
            appBar: AppBarWidget(
              title: MusicStrings.localMusic.tr(),
            ),
            body: !_hasPermission
                ? _CheckPermission(
                    onPressed: () => checkAndRequestPermissions(retry: true))
                : FutureBuilder<List<SongModel>>(
                    // Default values:
                    future: _audioQuery.querySongs(
                      sortType: null,
                      orderType: OrderType.ASC_OR_SMALLER,
                      uriType: UriType.EXTERNAL,
                      ignoreCase: true,
                    ),
                    builder: (context, item) {
                      if (item.hasError) {
                        return Text(item.error.toString(),
                            style: context.bodyMedium.colorExt(PinnedColors.textPrimary));
                      }
                      if (item.data == null) {
                        return const AppLoading();
                      }

                      // Filter songs to only include valid audio extensions
                      const validAudioExtensions = [
                        'aac',
                        'midi',
                        'mp3',
                        'wav',
                        'm4a',
                        'flac',
                        'wma',
                        'opus',
                        'amr',
                      ];
                      final List<SongModel> filteredSongs =
                          item.data?.where((song) {
                                final uri = song.data;
                                if (uri.isEmpty) return false;
                                final extension =
                                    uri.split('.').last.toLowerCase();
                                return validAudioExtensions.contains(extension);
                              }).toList() ??
                              [];

                      final List<SongModel> finalSongs = filteredSongs;

                      if (finalSongs.isEmpty == true) {
                        return Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          crossAxisAlignment: CrossAxisAlignment.center,
                          children: [
                            Center(
                              child: Image.asset(
                                MusicAssets.noData,
                                scale: 3,
                              ),
                            ),
                            AppSpace.md.hBox,
                            Center(
                              child: TextWidget(
                                MusicStrings.noMusic.tr(),
                                style: context.bodyMedium.w700
                                    .colorExt(ColorManager.textPrimary),
                              ),
                            ),
                          ],
                        );
                      }
                      if (di<MusicRoomBloc>().state.isSongPlaying == true &&
                          di<MusicRoomBloc>().state.musicesInRoom.isNotEmpty) {
                        for (int i = 0; i < (finalSongs.length); i++) {
                          if (di<MusicRoomBloc>()
                                  .state
                                  .musicesInRoom[
                                      di<MusicRoomBloc>().state.nowPlaying]
                                  .id ==
                              finalSongs[i].id) {
                            indexMusic = i;
                            break;
                          }
                        }
                      }

                      return Column(
                        children: [
                          Expanded(
                            child: ListView.builder(
                              itemCount: finalSongs.length,
                              itemBuilder: (context, index) {
                                return GestureDetector(
                                  onLongPress: () {
                                    for (int i = 0;
                                        i <
                                            di<MusicRoomBloc>()
                                                .state
                                                .musicesInRoom
                                                .length;
                                        i++) {
                                      if (di<MusicRoomBloc>()
                                              .state
                                              .musicesInRoom[i]
                                              .id ==
                                          finalSongs[index].id) {
                                        AppDialog.open(context: context, builder: (_) {
                                            return AppDialog.animated(
                                              titleColor: PinnedColors.textPrimary,
                                              color: PinnedColors.gold,
                                                title: MusicStrings.removeSong
                                                    .tr(),
                                                child: TextWidget(
                                                  MusicStrings.areYouSureDeleteMusic
                                                      .tr(),
                                                  style: context.bodyMedium.colorExt(PinnedColors.textPrimary),
                                                ),
                                                onTap: () async {
                                                  di<MusicRoomBloc>().add(
                                                      DeleteMusicRoomFromCacheEvent(
                                                          i));
                                                  context.popRoute();
                                                  if (di<MusicRoomBloc>()
                                                      .state
                                                      .musicesInRoom
                                                      .isNotEmpty) {
                                                    di<MusicRoomBloc>().add(
                                                        const SetIndexSongPlayingRoomEvent(
                                                            0));
                                                  }
                                                });
                                          });

                                        break;
                                      }
                                    }
                                  },
                                  child: AppListRow(title: finalSongs[index].title, subtitle: '${MusicStrings.artist.tr()}: ${finalSongs[index].artist ?? "N/A"} ', chevron: false, trailing: state.musicesInRoom.any((music) =>
                                            music.id == finalSongs[index].id)
                                        ? IconButton(
                                            onPressed: () async {
                                              for (int i = 0;
                                                  i <
                                                      di<MusicRoomBloc>()
                                                          .state
                                                          .musicesInRoom
                                                          .length;
                                                  i++) {
                                                if (di<MusicRoomBloc>()
                                                        .state
                                                        .musicesInRoom[i]
                                                        .id ==
                                                    finalSongs[index].id) {
                                                  setState(() {
                                                    indexMusic = index;
                                                  });
                                                  if (di<MusicRoomBloc>()
                                                              .state
                                                              .isSongPlaying ==
                                                          false ||
                                                      di<MusicRoomBloc>()
                                                              .state
                                                              .nowPlaying !=
                                                          i) {
                                                    di<MusicRoomBloc>().add(
                                                        PlayMusicRoomEvent(
                                                            index: i));
                                                  } else {
                                                    try {
                                                      if (di<MusicRoomBloc>()
                                                          .state
                                                          .isPlayingSongInnerDialogUi) {
                                                        await di<MusicRoomBloc>()
                                                            .state
                                                            .audioPlayer
                                                            .pause();
                                                      } else {
                                                        await di<MusicRoomBloc>()
                                                            .state
                                                            .audioPlayer
                                                            .resume();
                                                      }
                                                    } catch (_) {}
                                                    di<MusicRoomBloc>().add(
                                                        const ControlPlayingMusicRoomEvent());
                                                  }
                                                  break;
                                                }
                                              }
                                            },
                                            icon: indexMusic == index &&
                                                    di<MusicRoomBloc>()
                                                            .state
                                                            .isSongPlaying ==
                                                        true
                                                ? Icon(
                                                    Icons.pause_circle_outline,
                                                    color: PinnedColors.gold,
                                                    size: 30.sp,
                                                  )
                                                : Icon(
                                                    Icons.play_circle_outline,
                                                    size: 30.sp,
                                                    color: PinnedColors.gold,
                                                  ),
                                          )
                                        : InkWell(
                                            borderRadius: 15.radius,
                                            onTap: () async {
                                              di<MusicRoomBloc>().add(
                                                AddMusicRoomToCacheEvent(
                                                    model: finalSongs[index]),
                                              );
                                            },
                                            child: Container(
                                              decoration: BoxDecoration(
                                                  color:
                                                      ColorManager.transparent,
                                                  borderRadius: 15.radius,
                                                  border: Border.all(
                                                      color: ColorManager
                                                          .primary)),
                                              padding: context.paddingSymmetric(
                                                  vertical: 6, horizontal: 20),
                                              child: TextWidget(
                                                StringManager.add.tr(),
                                                style: context.bodySmall.w700
                                                    .colorExt(
                                                        PinnedColors.gold),
                                                textAlign: TextAlign.center,
                                              ),
                                            ),
                                          ), leading: QueryArtworkWidget(
                                      artworkBorder: 8.radius,
                                      controller: _audioQuery,
                                      id: finalSongs[index].id,
                                      artworkFit: BoxFit.fill,
                                      artworkHeight: 80.h,
                                      artworkWidth: 80.w,
                                      type: ArtworkType.AUDIO,
                                    )),
                                );
                              },
                            ),
                          ),
                        ],
                      );
                    },
                  ),
          ),
        );
      },
    );
  }
}
