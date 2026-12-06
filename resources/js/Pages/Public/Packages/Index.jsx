import PublicPackagesSection from '@/Components/PublicPackagesSection';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

export default function PackagesIndex({
    packages = {},
    eventCategories = [],
    approvedSuppliers = [],
    filters = {},
    curatedPackages = [],
    selectedPackage = null,
}) {
    return (
        <PublicLayout title="Our Packages & Services">
            <Head>
                <meta
                    name="description"
                    content="Explore curated individual and collaborative team packages from our trusted event and wedding partners."
                />
            </Head>

            {/* Header Title Section */}
            <div className="bg-[#F8F5EF] pt-12 pb-6 border-b border-[#EFE7D8]/60">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                    <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#EFE7D8]/80 border border-[#DCC9A8]/60 text-[#A87520] text-[11px] font-bold tracking-wider uppercase mb-3">
                        <span className="w-1.5 h-1.5 rounded-full bg-[#C99632]" />
                        Tailored Event Solutions
                    </div>
                    <h1 className="font-serif text-3xl sm:text-4xl lg:text-5xl font-bold text-[#24221E] tracking-tight">
                        Our Packages &amp; Services
                    </h1>
                    <p className="mt-3 text-sm sm:text-base text-[#77736C] max-w-2xl mx-auto leading-relaxed">
                        Explore expertly curated event packages, collaborative team bundles, and professional services from our verified event partners.
                    </p>
                </div>
            </div>

            {/* Curated Packages Section (All Packages, Individual, Team, Search, Filters, Sorting) */}
            <PublicPackagesSection
                packages={packages}
                eventCategories={eventCategories}
                approvedSuppliers={approvedSuppliers}
                filters={filters}
                routeName="packages.index"
                curatedPackages={curatedPackages}
                initialSelectedPackage={selectedPackage}
            />
        </PublicLayout>
    );
}
