part of '../create_room_page.dart';

class _FormAddInfoBody extends StatefulWidget {
  final bool isLive;

  const _FormAddInfoBody({this.isLive = false});

  @override
  State<_FormAddInfoBody> createState() => _FormAddInfoBodyState();
}

class _FormAddInfoBodyState extends State<_FormAddInfoBody> {
  @override
  void initState() {
    if (di<CreateRoomBloc>().state.typesRoomState != RequestState.loaded) {
      di<CreateRoomBloc>().add(GetTypesRoomEvent());
    }
    if (di<CreateRoomBloc>().state.createPaidRoomState != RequestState.loaded) {
      di<CreateRoomBloc>().add(CreatePaidRoomEvent());
    }
    super.initState();
  }

  @override
  void dispose() {
    di<CreateRoomBloc>().add(DisposeEvent());
    super.dispose();
  }

  int roomType = -1;

  /// What the paid audio room was confirmed at; null for a free create.
  int? _confirmedPrice;

  /// `room_settings` read now, for this create; null when the read failed.
  Future<CreatePaidRoomEntity?> _reloadRoomSettings() async {
    final bloc = di<CreateRoomBloc>();
    bloc.add(CreatePaidRoomEvent());
    final settled = await bloc.stream
        .firstWhere((s) =>
            s.createPaidRoomState.isLoaded || s.createPaidRoomState.isError)
        .timeout(const Duration(seconds: 15), onTimeout: () => bloc.state);
    return settled.createPaidRoomState.isLoaded
        ? settled.createPaidRoomEntity
        : null;
  }

  /// The create request state the listener last saw, so a refusal is
  /// reported once, not again on every unrelated state change.
  RequestState? _lastReqState;

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<CreateRoomBloc, CreateRoomStates>(
      bloc: di<CreateRoomBloc>(),
      builder: (context, state) {
        return Form(
          key: state.formKey,
          child: Padding(
            padding: context.paddingSymmetric(horizontal: 20),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                AppSpace.lg.hBox,
                AppTextField.styled(
                  contentPadding: context.paddingZero(),
                  maxLength: 100,
                  enabledBorder: UnderlineInputBorder(
                    borderSide:
                        BorderSide(color: AppRole.borderStrong),
                  ),
                  border: UnderlineInputBorder(
                    borderSide: BorderSide(color: AppRole.accentEdge),
                  ),
                  focusedBorder: UnderlineInputBorder(
                    borderSide: BorderSide(color: AppRole.accentEdge),
                  ),
                  errorBorder:
                      const UnderlineInputBorder(borderSide: BorderSide.none),
                  label: TextWidget(
                    RoomStrings.enterRoomName.tr(),
                    style: context.bodyMedium.colorExt(
                      AppRole.textSecondary,
                    ),
                  ),
                  RoomStrings.enterRoomName.tr(),
                  cursorColor: AppRole.textPrimary,
                  textColor: AppRole.textPrimary,
                  hintStyle:
                      context.bodyLarge.colorExt(AppRole.textSecondary),
                  validator: (value) {
                    if (value == "") {
                      return StringManager.requiredField.tr();
                    } else {
                      return null;
                    }
                  },
                  controller: state.name,
                  maxLines: 8,
                ),
                AppSpace.lg.hBox,
                AppTextField.styled(
                  contentPadding: context.paddingZero(),
                  maxLength: 100,
                  enabledBorder: UnderlineInputBorder(
                    borderSide:
                        BorderSide(color: AppRole.borderStrong),
                  ),
                  border: UnderlineInputBorder(
                    borderSide: BorderSide(color: AppRole.accentEdge),
                  ),
                  focusedBorder: UnderlineInputBorder(
                    borderSide: BorderSide(color: AppRole.accentEdge),
                  ),
                  errorBorder:
                      const UnderlineInputBorder(borderSide: BorderSide.none),
                  label: TextWidget(
                    RoomStrings.enterRoomIntro.tr(),
                    style: context.bodyMedium.colorExt(
                      AppRole.textSecondary,
                    ),
                  ),
                  validator: (value) {
                    if (value == "") {
                      return StringManager.requiredField.tr();
                    } else {
                      return null;
                    }
                  },
                  RoomStrings.enterRoomIntro.tr(),
                  cursorColor: AppRole.textPrimary,
                  textColor: AppRole.textPrimary,
                  hintStyle:
                      context.bodyLarge.colorExt(AppRole.textSecondary),
                  controller: state.bio,
                  maxLines: 8,
                ),
                AppSpace.xxxl.hBox,
                TextWidget(
                  RoomStrings.selectRoomTyp.tr(),
                  style: context.bodySmall.w500
                      .colorExt(AppRole.textSecondary)
                      .size(14),
                ),
                AppSpace.xl.hBox,
                AppAsyncView(
                  accentColor: PinnedColors.gold,
                  reqState: state.typesRoomState,
                  title: "",
                  subTitle: "",
                  child: GridView.builder(
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    itemCount: state.typesRoom.length,
                    gridDelegate:
                        const SliverGridDelegateWithFixedCrossAxisCount(
                      crossAxisCount: 2,
                      crossAxisSpacing: 5,
                      mainAxisSpacing: 4.5,
                      childAspectRatio: 4.5,
                    ),
                    itemBuilder: (context, index) {
                      final type = state.typesRoom[index];
                      final isSelected = state.selectedRoomTypeId == type.id;

                      return GestureDetector(
                        onTap: () {
                          di<CreateRoomBloc>()
                              .add(SelectRoomTypeEvent(type.id));
                        },
                        child: Row(
                          crossAxisAlignment: CrossAxisAlignment.center,
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            AppCheckbox(value: isSelected, onChanged: (value) {
                                di<CreateRoomBloc>()
                                    .add(SelectRoomTypeEvent(type.id));
                              }),
                            Expanded(
                              child: TextWidget(
                                type.name,
                                textAlign: TextAlign.start,
                                style: context.bodyMedium.colorExt(
                                  isSelected
                                      ? AppRole.accentEdge
                                      : AppRole.textPrimary,
                                ),
                              ),
                            ),
                          ],
                        ),
                      );
                    },
                  ),
                ),
                130.hBox,
                Padding(
                  padding: context.paddingSymmetric(horizontal: 20),
                  child: AppButton.styled(
                    backgroundColor: PinnedColors.gold,
                    titleColor: PinnedColors.buttonText,
                    title: state.createPaidRoomEntity?.isPaidRoom == true &&
                            !widget.isLive
                        ? RoomStrings.createRoomWillCostValue.tr(namedArgs: {
                            'coins':
                                state.createPaidRoomEntity?.paidRoomAmount ??
                                    "0",
                          })
                        : RoomStrings.createRoomDefult.tr(),
                    isLoading: state.reqState.isLoading,
                    onPressed: () async {
                      if (state.formKey.currentState?.validate() == true) {
                        if (state.image == null) {
                          AppToast.error(context, RoomStrings.addInfoRoomSubtitle.tr());
                        } else if (!RoomTextFilter.allowsAll([state.name.text, state.bio.text])) {
                          // the word filter told the user which word stopped the name or the announcement
                          return;
                        } else {
                          // Room category is optional (owner decision,
                          // 2026-09-20): selectedRoomTypeId stays -1 when the
                          // host skips the picker, so we send no room_type at
                          // all rather than the sentinel id.
                          final roomType = state.selectedRoomTypeId == -1
                              ? null
                              : state.selectedRoomTypeId.toString();
                          final type = widget.isLive ? 'live' : 'audio';
                          // RoomRepoService charges paid_room_amount for an
                          // AUDIO room only; a live room is free whatever
                          // paid_room says, so it gets no confirm. An audio
                          // room re-reads room_settings first (see
                          // confirmAudioRoomCharge).
                          if (type == 'audio') {
                            final charge = await confirmAudioRoomCharge(
                              context,
                              loadSettings: _reloadRoomSettings,
                              roomName: state.name.text,
                            );
                            if (!charge.proceed) return;
                            _confirmedPrice = charge.price;
                            di<CreateRoomBloc>().add(
                              CreateAudioRoomEvent(
                                roomName: state.name.text,
                                roomCover: state.image,
                                password: '',
                                roomIntero: state.bio.text,
                                roomType: roomType,
                                type: type,
                              ),
                            );
                          } else {
                            _confirmedPrice = null;
                            di<CreateRoomBloc>().add(
                              CreateAudioRoomEvent(
                                roomName: state.name.text,
                                roomCover: state.image,
                                password: '',
                                type: type,
                                roomIntero: state.bio.text,
                                roomType: roomType,
                              ),
                            );
                          }
                        }
                      }
                    },
                  ),
                ),
              ],
            ),
          ),
        );
      },
      listener: (context, state) {
        if (state.createPaidRoomEntity?.isPaidRoom == true &&
            state.createPaidRoomState.isLoaded) {
          Places.call('wallet.balance', {'op': 'refresh'});
        }
        // Only on the transition INTO error: this listener also fires for
        // createPaidRoomState changes, and reqState can still read error then.
        if (state.reqState.isError && _lastReqState != RequestState.error) {
          Places.call('wallet.spend_failure', {'context': context, 'price': _confirmedPrice, 'message': state.createRoomMsg, 'fixedPalette': true});
        }
        _lastReqState = state.reqState;
      },
      listenWhen: (prev, curr) =>
          prev.reqState != curr.reqState ||
          prev.createPaidRoomState != curr.createPaidRoomState,
    );
  }
}
