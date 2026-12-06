import EventCategoriesContent from '@/Components/EventCategoriesContent';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

export default function EventsIndex({ categories = [] }) {
    return (
        <PublicLayout title="Event Categories">
            <Head>
                <meta name="description" content="Choose from a variety of events and find the perfect event partners, packages, and services for your special occasion." />
            </Head>

            <EventCategoriesContent categories={categories} isCustomer={false} />
        </PublicLayout>
    );
}
