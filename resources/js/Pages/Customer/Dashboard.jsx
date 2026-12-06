import FeaturedSuppliersSection from '@/Components/FeaturedSuppliersSection';
import HeroBanner from '@/Components/HeroBanner';
import TopPackagesSection from '@/Components/TopPackagesSection';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head, Link, usePage } from '@inertiajs/react';

export default function Dashboard({
    banners = [],
    sections = {},
    featuredSuppliers = [],
    topPackages = [],
    eventCategories = [],
    highlights = [],
}) {
    const { auth } = usePage().props;
    const user = auth?.user;

    // Highlight icons mapping matching Welcome page
    const getHighlightIcon = (iconName) => {
        switch (iconName) {
            case 'shield-check':
                return (
                    <svg className="w-6 h-6 text-[#A87520]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                    </svg>
                );
            case 'sparkles':
                return (
                    <svg className="w-6 h-6 text-[#A87520]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                    </svg>
                );
            case 'calendar-check':
                return (
                    <svg className="w-6 h-6 text-[#A87520]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                );
            case 'gift':
            default:
                return (
                    <svg className="w-6 h-6 text-[#A87520]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>
                );
        }
    };

    return (
        <DashboardLayout>
            <Head title="Customer Dashboard - Event & Wedding Partner Management" />

            <div className="w-full bg-[#F8F5EF] min-h-screen text-[#24221E] pb-24">
                {/* ========================================================================= */}
                {/* 1. HERO BANNER SLIDER (Identical to Welcome page & Shared Component)       */}
                {/* ========================================================================= */}
                <HeroBanner
                    banners={banners}
                    isActive={sections.hero_slider?.is_active !== false}
                    isCustomer={true}
                />

                {/* ========================================================================= */}
                {/* 2. HIGHLIGHTS FEATURE BAR                                                 */}
                {/* ========================================================================= */}
                {sections.feature_highlights?.is_active !== false && (
                    <section className="relative z-20 -mt-8 sm:-mt-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
                            {(highlights && highlights.length > 0 ? highlights : [
                                { icon: 'shield-check', title: 'Trusted Event Partners', subtitle: 'Verified & Professional' },
                                { icon: 'sparkles', title: 'Quality Services', subtitle: 'Premium Experience' },
                                { icon: 'calendar-check', title: 'Easy Booking', subtitle: 'Simple & Secure' },
                                { icon: 'gift', title: 'Best Packages', subtitle: 'For Every Occasion' },
                            ]).map((item, index) => (
                                <div
                                    key={index}
                                    className="flex items-center gap-4 p-5 rounded-2xl bg-white border border-[#EFE7D8] shadow-sm hover:shadow-md transition-all duration-200 hover:-translate-y-0.5 group"
                                >
                                    <div className="w-12 h-12 rounded-xl bg-[#EFE7D8]/80 border border-[#DCC9A8]/40 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                        {getHighlightIcon(item.icon)}
                                    </div>
                                    <div>
                                        <h3 className="font-serif font-bold text-sm text-[#24221E] leading-tight">
                                            {item.title}
                                        </h3>
                                        <p className="text-xs text-[#77736C] mt-0.5 font-medium">
                                            {item.subtitle}
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {/* ========================================================================= */}
                {/* 3. FEATURED SUPPLIERS SECTION (Single Source of Truth)                     */}
                {/* ========================================================================= */}
                <FeaturedSuppliersSection
                    featuredSuppliers={featuredSuppliers}
                    eventCategories={eventCategories}
                    isActive={sections.featured_suppliers?.is_active !== false}
                    title={sections.featured_suppliers?.title || 'Featured Event Partners'}
                    subtitle={sections.featured_suppliers?.subtitle || 'Verified premier event partners with exemplary ratings and proven event execution.'}
                    isCustomer={true}
                />

                {/* ========================================================================= */}
                {/* 4. TOP PACKAGES SECTION (Single Source of Truth)                           */}
                {/* ========================================================================= */}
                <TopPackagesSection
                    topPackages={topPackages}
                    isActive={true}
                    isCustomer={true}
                />
            </div>
        </DashboardLayout>
    );
}