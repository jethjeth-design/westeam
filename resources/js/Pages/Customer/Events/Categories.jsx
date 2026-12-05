import EventCategoriesContent from '@/Components/EventCategoriesContent';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head } from '@inertiajs/react';

export default function Categories({ categories = [] }) {
    return (
        <DashboardLayout>
            <Head title="Event Categories - Westeam" />

            <EventCategoriesContent categories={categories} isCustomer={true} />
        </DashboardLayout>
    );
}
