part of '../../setting/view/setting_page.dart';

class AdminsRoomPage extends StatefulWidget {
  final String ownerId;
  final bool isAdmin;
  final bool isRoomManager;

  const AdminsRoomPage(
      {required this.ownerId,
      super.key,
      this.isAdmin = false,
      this.isRoomManager = false});

  @override
  State<AdminsRoomPage> createState() => _AdminsRoomPageState();
}

class _AdminsRoomPageState extends State<AdminsRoomPage> {
  @override
  void initState() {
    di<AdminRoomBloc>().add(GetAdminsEvent(
      ownerId: widget.ownerId,
      roomId: RoomData.instance.room.id.toString(),
    ));
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    final title = di<RoomStateManager>().isInAudioRoom
        ? RoomStrings.noAdmins.tr()
        : RoomStrings.noAdminsLive.tr();
    final subTitle = di<RoomStateManager>().isInAudioRoom
        ? RoomStrings.noAdminsEmptySubTitle.tr()
        : RoomStrings.noAdminsEmptySubTitleLive.tr();
    return widget.isRoomManager
        ? Container(
            color: ColorManager.white,
            child: BlocBuilder<AdminRoomBloc, AdminRoomStates>(
              bloc: di<AdminRoomBloc>(),
              buildWhen: (prev, curr) =>
                  prev.adminsReqState != curr.adminsReqState ||
                  prev.admins != curr.admins,
              builder: (context, state) {
                return RefreshIndicatorWidget(
                  color: PinnedColors.gold,
                  onRefresh: () async {
                    di<AdminRoomBloc>().add(GetAdminsEvent(
                      ownerId: widget.ownerId,
                      roomId: RoomData.instance.room.id.toString(),
                    ));
                  },
                  child: AppAsyncView(
                    accentColor: PinnedColors.gold,
                    reqState: state.adminsReqState,
                    title: title,
                    subTitle: subTitle,
                    titleStyle: context.bodyLarge.bold
                        .colorExt(PinnedColors.textPrimary),
                    onTap: () => di<AdminRoomBloc>().add(GetAdminsEvent(
                      ownerId: widget.ownerId,
                      roomId: RoomData.instance.room.id.toString(),
                    )),
                    child: ListView.separated(
                      padding: context.paddingZero(),
                      itemCount: state.admins.length,
                      separatorBuilder: (context, state) {
                        return Container(
                          color: ColorManager.grey.withValues(alpha: 0.1),
                          height: 1.h,
                          width: ScreenUtil().screenWidth,
                        );
                      },
                      itemBuilder: (context, index) {
                        return UserRowWidget(
                          isAdmin: true,
                          ownerId: widget.ownerId.toString(),
                          frame: ProfileAvatarOverlay.of(state.admins[index].extras)?.url ?? '',
                          frameType: ProfileAvatarOverlay.of(state.admins[index].extras)?.type ?? '',
                          vip: ProfileNameLook.of(state.admins[index].extras).emblem,
                          image: state.admins[index].profile?.image ?? "",
                          name: state.admins[index].name ?? "",
                          id: state.admins[index].id.toString(),
                          gender: state.admins[index].profile?.gender ?? 1,
                          senderImage:
                              UserTiers.of(state.admins[index].extras).senderPlate ?? "",
                          receiverImage:
                              UserTiers.of(state.admins[index].extras).receiverPlate ?? "",
                          uid: state.admins[index].uidText,
                          age: 0,
                          // كان ناقص: int.parse خام على لون بيجي من اللوحة —
                          // FormatException بيكسر قائمة أدمنات الغرفة كلها.
                          coloredName:
                              Methods.safeHexColor(ProfileNameLook.of(state.admins[index].extras).nameColor) ??
                                  ColorManager.black,
                          imageColorEntity:
                              state.admins[index].imageColorEntity,
                          specialId: IdViews.of(state.admins[index].extras).number,
                          idImage: state.admins[index].idImage ?? '',
                        );
                      },
                    ),
                  ),
                );
              },
            ),
          )
        : AppScaffold(
            backgroundColor: ColorManager.white,
            appBar: const AppBarWidget(
              title: RoomStrings.roomManager,
            ),
            // Demote refreshes the list itself (UserRowWidget re-dispatches
            // GetAdminsEvent), so no add/remove req-state listener is needed.
            body: BlocBuilder<AdminRoomBloc, AdminRoomStates>(
              bloc: di<AdminRoomBloc>(),
              builder: (context, state) {
                return RefreshIndicatorWidget(
                  color: PinnedColors.gold,
                  onRefresh: () async {
                    di<AdminRoomBloc>().add(GetAdminsEvent(
                      ownerId: widget.ownerId,
                      roomId: RoomData.instance.room.id.toString(),
                    ));
                  },
                  child: AppAsyncView(
                    accentColor: PinnedColors.gold,
                    reqState: state.adminsReqState,
                    title: RoomStrings.noAdmins.tr(),
                    subTitle: RoomStrings.noAdminsEmptySubTitle.tr(),
                    titleStyle: context.bodyLarge.bold
                        .colorExt(PinnedColors.textPrimary),
                    onTap: () => di<AdminRoomBloc>().add(GetAdminsEvent(
                      ownerId: widget.ownerId,
                      roomId: RoomData.instance.room.id.toString(),
                    )),
                    child: ListView.separated(
                      padding: context.paddingZero(),
                      itemCount: state.admins.length,
                      separatorBuilder: (context, state) {
                        return Container(
                          color: ColorManager.grey.withValues(alpha: 0.1),
                          height: 1.h,
                          width: ScreenUtil().screenWidth,
                        );
                      },
                      itemBuilder: (context, index) {
                        return UserRowWidget(
                          isAdmin: true,
                          ownerId: widget.ownerId.toString(),
                          frame: ProfileAvatarOverlay.of(state.admins[index].extras)?.url ?? '',
                          frameType: ProfileAvatarOverlay.of(state.admins[index].extras)?.type ?? '',
                          vip: ProfileNameLook.of(state.admins[index].extras).emblem,
                          image: state.admins[index].profile?.image ?? "",
                          name: state.admins[index].name ?? "",
                          id: state.admins[index].id.toString(),
                          gender: state.admins[index].profile?.gender ?? 1,
                          senderImage:
                              UserTiers.of(state.admins[index].extras).senderPlate ?? "",
                          receiverImage:
                              UserTiers.of(state.admins[index].extras).receiverPlate ?? "",
                          age: 0,
                          uid: state.admins[index].uidText,
                          // كان ناقص: int.parse خام على لون بيجي من اللوحة —
                          // FormatException بيكسر قائمة أدمنات الغرفة كلها.
                          coloredName:
                              Methods.safeHexColor(ProfileNameLook.of(state.admins[index].extras).nameColor) ??
                                  ColorManager.black,
                          imageColorEntity:
                              state.admins[index].imageColorEntity,
                          specialId: IdViews.of(state.admins[index].extras).number,
                          idImage: state.admins[index].idImage ?? '',
                        );
                      },
                    ),
                  ),
                );
              },
            ),
          );
  }
}
