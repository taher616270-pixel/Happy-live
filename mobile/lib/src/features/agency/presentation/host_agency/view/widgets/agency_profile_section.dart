import 'package:general/src/features/agency/agency_strings.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/agency/domain/my_agency.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/manager_show_agency/show_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/show_hosts_agency.dart';

/// Key of the visited user's agency in [UserProfileSubject.data] (the raw `agency` object a user carries).

/// The "Agency" block on someone's profile: a card that opens the agency's page. Draws nothing for a user in no agency.
class AgencyProfileSection extends StatelessWidget {
  const AgencyProfileSection({super.key, required this.agency});

  final MyHostsAgencyEntity? agency;

  @override
  Widget build(BuildContext context) {
    final agency = this.agency;
    if (agency == null) return const SizedBox.shrink();

    return Padding(
      padding: EdgeInsets.only(bottom: AppSpace.lg.h),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 4.w,
                height: 18.h,
                decoration: BoxDecoration(
                  color: ColorManager.primary,
                  borderRadius: BorderRadius.circular(AppRadius.sm.r),
                ),
              ),
              8.wBox,
              Text(
                AgencyStrings.agency1.tr(),
                style: TextStyle(
                  color: ColorManager.textPrimary,
                  fontSize: 16.sp,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ),
          8.hBox,
          GestureDetector(
            onTap: () {
              di<ShowAgencyBloc>().add(
                  ShowAgencyEvent(agencyId: agency.id, isFirstLoading: true));
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => const ShowHostsAgency(
                    agencyData: null,
                    isProfile: true,
                  ),
                ),
              );
            },
            child: Container(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.lg.h),
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  colors: [AppRole.accent, AppRole.accentText],
                  begin: Alignment.centerRight,
                  end: Alignment.centerLeft,
                ),
                borderRadius: BorderRadius.circular(AppRadius.md.r),
              ),
              child: Row(
                children: [
                  Icon(Icons.arrow_back_ios,
                      color: AppRole.onDark.withValues(alpha: 0.7),
                      size: 16.sp),
                  const Spacer(),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(
                        agency.name ?? '',
                        style: TextStyle(
                          color: AppRole.onDark,
                          fontSize: 15.sp,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      4.hBox,
                      Row(
                        children: [
                          Text(
                            agency.memberCount?.toString() ?? '0',
                            style: TextStyle(
                              color: AppRole.onDark.withValues(alpha: 0.8),
                              fontSize: 12.sp,
                            ),
                          ),
                          4.wBox,
                          Icon(Icons.people_outline,
                              color: AppRole.onDark.withValues(alpha: 0.8),
                              size: 14.sp),
                        ],
                      ),
                    ],
                  ),
                  12.wBox,
                  EntityImage(
                    image: EndPoints.getImage(agency.img ?? ''),
                    name: agency.name ?? '',
                    size: 55.w,
                    boxFit: BoxFit.cover,
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Order 10: before the family, the supporters and the CP block.
final UserProfileSection agencyProfileSection = UserProfileSection(
  id: 'agency',
  order: 10,
  feature: 'agencies',
  subjectBuilder: (context, subject) => AgencyProfileSection(
    agency: myAgencyField.parse(subject.data['agency']),
  ),
);
