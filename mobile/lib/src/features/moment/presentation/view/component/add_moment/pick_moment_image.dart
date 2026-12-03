part of 'package:general/src/features/moment/presentation/view/component/add_moment/add_moment_screen.dart';

class _PickMomentImageBody extends StatelessWidget {
  const _PickMomentImageBody({required this.moment});
  final String moment;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<MomentBloc, MomentStates>(
      bloc: di<MomentBloc>(),
      buildWhen: (prev, curr) => prev.multiImages != curr.multiImages,
      builder: (context, state) {
        return ListView.builder(
          scrollDirection: Axis.horizontal,
          itemBuilder: (context, index) {
            return index == state.multiImages.length
                ? GestureDetector(
                    onTap: () {
                      di<MomentBloc>().add(const PickMultiPicEvent());
                    },
                    child: Container(
                      width: 80.0.w,
                      height: 80.0.w,
                      margin: EdgeInsetsDirectional.symmetric(vertical: AppSpace.lg.h, horizontal: AppSpace.md.w),
                      color: ColorManager.transparent,
                      child: const AppIcon(Icons.add, size: 30, tone: AppIconTone.secondary),
                    ),
                  )
                : Stack(
                    alignment: Alignment.center,
                    children: [
                      Container(
                        width: 80.0.w,
                        height: 80.0.w,
                        alignment: Alignment.topRight,
                        margin: EdgeInsetsDirectional.only(start: AppSpace.md.w),
                        padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.xs.w, vertical: AppSpace.xs.h),
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(AppRadius.sm.r),
                          image: DecorationImage(
                            image: FileImage(
                              File(state.multiImages[index].path),
                            ),
                            fit: BoxFit.cover,
                          ),
                        ),
                        child: InkWell(
                          onTap: () {
                            di<MomentBloc>().add(RemoveMultiPickedImageEvent(
                              moment: moment,
                                element: index));
                          },
                          child: Container(
                            decoration: BoxDecoration(
                              color: AppRole.shadow(0.6),
                              shape: BoxShape.circle,
                            ),
                            child: Icon(
                                size: 20.h,
                                color: AppRole.onDark,
                                Icons.clear),
                          ),
                        ),
                      ),
                    ],
                  );
          },
          itemCount:
              state.multiImages.isNotEmpty ? state.multiImages.length + 1 : 1,
        );
      },
    );

  }
}
