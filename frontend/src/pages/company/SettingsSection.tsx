import { Outlet } from 'react-router';
import { SectionNav } from '@/components/domain/SectionNav';
import { PageHeader } from '@/components/ui/Page';

export default function SettingsSection() {
  return (
    <>
      <PageHeader title="Settings" description="Regional preferences, working hours and operational rules for your company." />
      <SectionNav
        links={[
          { to: '/app/settings', label: 'General' },
          { to: '/app/settings/vehicle-categories', label: 'Vehicle categories' },
        ]}
      />
      <Outlet />
    </>
  );
}
