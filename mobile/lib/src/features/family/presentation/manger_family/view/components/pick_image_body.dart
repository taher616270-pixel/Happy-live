part of '../manger_family_page.dart';

class _PickImageBody extends StatelessWidget {
  const _PickImageBody({required this.managerFamilyBloc, this.path});

  final ManagerFamilyBloc managerFamilyBloc;
  final String? path;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<ManagerFamilyBloc, ManagerFamilyStates>(
      bloc: di<ManagerFamilyBloc>(),
      buildWhen: (prev, curr) => prev.pathImage != curr.pathImage,
      builder: (context, state) {
        return Align(
          alignment: AlignmentDirectional.topCenter,
          child: InkWell(
            onTap: () => managerFamilyBloc.add(PickImageEvent(context: context)),
            borderRadius: BorderRadius.circular(AppRadius.full),
            child: Stack(
              clipBehavior: Clip.none,
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(AppRadius.full),
                  child: SizedBox(
                    child: managerFamilyBloc.state.pathImage.isEmpty &&
                            path == null
                        ? Container(
                            padding: context.paddingAll(AppSpace.xxl),
                            decoration: BoxDecoration(
                                borderRadius: BorderRadius.circular(AppRadius.sm.r),
                                color: AppRole.shadow(0.3)),
                            child: Image.asset(
                              FamilyAssets.camera,
                              scale: 4,
                            ),
                          )
                        : path == null ||
                                managerFamilyBloc.state.pathImage.isNotEmpty
                            ? managerFamilyBloc.state.pathImage.isEmpty
                                ? null
                                : Container(
                                    width: 100.w,
                                    height: 100.h,
                                    decoration: BoxDecoration(
                                      borderRadius: BorderRadius.circular(AppRadius.full),
                                      image: DecorationImage(
                                        image: FileImage(File(
                                            managerFamilyBloc.state.pathImage)),
                                        fit: BoxFit.fill,
                                      ),
                                    ),
                                  )
                            : ImageViewWidget(
                                url: path ?? "",
                                boxFit: BoxFit.fill,
                                width: 100.w,
                                height: 100.h,
                                radius: 100.r,
                              ),
                  ),
                ),
                if (!(managerFamilyBloc.state.pathImage.isEmpty &&
                    path == null))
                  PositionedDirectional(
                    bottom: -5.h,
                    end: -1.w,
                    child: DecoratedBox(
                      decoration: BoxDecoration(color: ColorManager.primary, shape: BoxShape.circle),
                      child: Padding(
                        padding: EdgeInsets.all(AppSpace.xs.r),
                        child: const Icon(Icons.camera_alt_rounded, size: AppSize.iconSm),
                      ),
                    ),
                  )
              ],
            ),
          ),
        );
      },
    );
  }
}
