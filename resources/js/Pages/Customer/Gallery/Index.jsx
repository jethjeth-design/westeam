import GalleryContent from '@/Components/GalleryContent';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head } from '@inertiajs/react';

export default function GalleryIndex({ portfolios, pills = [], filters = {} }) {
    return (
        <DashboardLayout>
            <Head title="Our Gallery - Westeam" />

            <GalleryContent
                portfolios={portfolios}
                pills={pills}
                filters={filters}
                isCustomer={true}
            />
        </DashboardLayout>
    );
}
