import { Outlet } from 'react-router';
import { SectionNav } from '@/components/domain/SectionNav';
import { PageHeader } from '@/components/ui/Page';

export default function CompanySection() {
  return (
    <>
      <PageHeader title="Company & Branches" description="Your company profile, locations and organisational structure." />
      <SectionNav
        links={[
          { to: '/app/company', label: 'Profile', permission: 'company.profile.view' },
          { to: '/app/company/branches', label: 'Branches', permission: 'branches.view' },
          { to: '/app/company/departments', label: 'Departments', permission: 'departments.view' },
        ]}
      />
      <Outlet />
    </>
  );
}
