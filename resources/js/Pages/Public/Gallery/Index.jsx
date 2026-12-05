import GalleryContent from '@/Components/GalleryContent';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

export default function GalleryIndex({ portfolios, pills = [], filters = {} }) {
    return (
        <PublicLayout title="Our Gallery">
            <Head>
                <meta name="description" content="Explore beautiful moments captured by our talented event and wedding suppliers." />
            </Head>

            <GalleryContent
                portfolios={portfolios}
                pills={pills}
                filters={filters}
                isCustomer={false}
            />
        </PublicLayout>
    );
}
