import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/presentation/view/component/moment_header_pill.dart';
import 'package:general/src/features/moment/presentation/view/component/report_moment/problem_type.dart';
import '../../../../../../core/index.dart';

class MomentReportDialog extends StatefulWidget {
  final String momentId;
  const MomentReportDialog({super.key, required this.momentId});
  @override
  State<MomentReportDialog> createState() => _MomentReportDialogState();
}

class _MomentReportDialogState extends State<MomentReportDialog> {
  late TextEditingController detailsController;
  late TextEditingController contactController;

  @override
  void initState() {
    super.initState();
    detailsController = TextEditingController();
    contactController = TextEditingController();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      appBar: AppBarWidget(
        title: MomentStrings.flag.tr(),
        actions: [
          Center(
            child: BlocBuilder<MomentBloc, MomentStates>(
              bloc: di<MomentBloc>(),
              buildWhen: (prev, curr) => false,
              builder: (context, state) {
                return MomentHeaderPill(
                    label: StringManager.send.tr(),
                    onTap: () {
                      if (detailsController.text.isEmpty) {
                        AppToast.error(context, MomentStrings.pleaseEnterAllData.tr());
                      } else {
                        di<MomentBloc>().add(ReportMomentEvent(
                          context: context,
                          reportMomentParam: ReportMomentParam(
                              description: detailsController.text,
                              momentId: widget.momentId,
                              type: ProblemType
                                  .problems[
                                      ProblemType.seletedMomentProblem]
                                  .filedAs),
                        ));
                      }
                    });
              },
            ),
          ),
          AppSpace.md.wBox,
        ],
      ),
      backgroundColor: ColorManager.scaffoldBg,
      body: Padding(
        padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              AppSpace.xs.hBox,
              TextWidget(MomentStrings.typeOfProblem.tr(),
                  style: context.bodyLarge.w600),
              AppSpace.xl.hBox,
              const ProblemType(),
              AppSpace.section.hBox,
              Text(MomentStrings.details.tr(), style: context.bodyLarge.w600),
              AppSpace.md.hBox,
              AppTextField.styled(
                maxLines: 10,
                minLines: 5,
                MomentStrings.explainProblem.tr(),
                controller: detailsController,
                fillColor: ColorManager.surfaceCardColor,
                textColor: ColorManager.textPrimary,
                maxLength: 200,
                contentPadding: context.paddingZero(),
                enabledBorder: InputBorder.none,
                focusedBorder: InputBorder.none,
                errorBorder: InputBorder.none,
                focusedErrorBorder: InputBorder.none,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
