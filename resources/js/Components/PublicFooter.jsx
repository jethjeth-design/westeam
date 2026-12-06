import { Link } from '@inertiajs/react';

export default function PublicFooter({ isCustomer = false }) {
    const exploreLinks = isCustomer
        ? [
              { label: 'Home', href: route('customer.dashboard') },
              { label: 'Our Trusted Event Partners', href: route('customer.suppliers.index') },
              { label: 'Event Categories', href: route('customer.event-categories.index') },
              { label: 'Packages & Services', href: route('customer.packages.index') },
              { label: 'Inspiration Gallery', href: route('customer.gallery.index') },
          ]
        : [
              { label: 'Home', href: '/' },
              { label: 'Our Trusted Event Partners', href: '/suppliers' },
              { label: 'Event Categories', href: '/events' },
              { label: 'Packages & Services', href: '/packages' },
              { label: 'Inspiration Gallery', href: '/gallery' },
          ];

    const categoryItems = [
        { label: 'Weddings', category: 'Wedding' },
        { label: 'Birthdays & Milestones', category: 'Birthday' },
        { label: 'Debuts', category: 'Debut' },
        { label: 'Corporate Events & Galas', category: 'Corporate' },
        { label: 'Anniversaries', category: 'Anniversary' },
    ];

    return (
        <footer className="bg-[#24221E] text-white border-t border-[#DCC9A8]/20 pt-16 pb-12">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 md:grid-cols-4 gap-10 pb-12 border-b border-white/10">
                    {/* Brand Column */}
                    <div className="space-y-4 md:col-span-1">
                        <div className="flex items-center gap-3">
                            <div className="w-10 h-10 rounded-full border-2 border-[#C99632] flex items-center justify-center bg-[#24221E] shadow-sm">
                                <svg
                                    className="w-5 h-5 text-[#C99632]"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                >
                                    <circle cx="8" cy="12" r="5" />
                                    <circle cx="16" cy="12" r="5" />
                                </svg>
                            </div>
                            <div className="flex flex-col">
                                <span className="font-serif text-lg font-bold text-[#EFE7D8] leading-tight">
                                    Event & Wedding
                                </span>
                                <span className="text-[9px] uppercase font-bold tracking-[0.2em] text-[#C99632]">
                                    EVENT PARTNER MANAGEMENT
                                </span>
                            </div>
                        </div>
                        <p className="text-xs text-[#DFDAD4] leading-relaxed">
                            Connecting premier wedding and event partners with clients seeking extraordinary, stress-free celebrations.
                        </p>
                        <div className="pt-2">
                            <p className="text-xs italic text-[#DCC9A8]">
                                "Your Special Moments, Our Priority"
                            </p>
                        </div>
                    </div>

                    {/* Quick Navigation */}
                    <div>
                        <h4 className="font-serif text-sm font-bold text-[#EFE7D8] uppercase tracking-wider mb-4">
                            Explore
                        </h4>
                        <ul className="space-y-2.5 text-xs text-[#DFDAD4]">
                            {exploreLinks.map((item) => (
                                <li key={item.label}>
                                    <Link href={item.href} className="hover:text-[#C99632] transition-colors">
                                        {item.label}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>

                    {/* Categories */}
                    <div>
                        <h4 className="font-serif text-sm font-bold text-[#EFE7D8] uppercase tracking-wider mb-4">
                            Event Categories
                        </h4>
                        <ul className="space-y-2.5 text-xs text-[#DFDAD4]">
                            {categoryItems.map((item) => (
                                <li key={item.category}>
                                    <Link
                                        href={
                                            isCustomer
                                                ? route('customer.suppliers.index', { category: item.category })
                                                : `/suppliers?category=${item.category}`
                                        }
                                        className="hover:text-[#C99632] transition-colors"
                                    >
                                        {item.label}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>

                    {/* Contact & Partnership / Customer Action */}
                    <div>
                        <h4 className="font-serif text-sm font-bold text-[#EFE7D8] uppercase tracking-wider mb-4">
                            {isCustomer ? 'Plan Your Event' : 'For Event Partners'}
                        </h4>
                        <p className="text-xs text-[#DFDAD4] leading-relaxed mb-4">
                            {isCustomer
                                ? 'Ready to bring your celebration to life? Connect with verified event partners or start your booking today.'
                                : 'Are you a passionate event professional, caterer, or photographer? Join our curated event partner network.'}
                        </p>
                        <Link
                            href={isCustomer ? route('customer.bookings.create') : route('supplier.register')}
                            className="inline-block px-5 py-2.5 rounded-full border border-[#C99632] text-[#C99632] hover:bg-[#C99632] hover:text-white text-xs font-bold tracking-wider uppercase transition-all duration-200"
                        >
                            {isCustomer ? 'Book an Event' : 'Become a Partner'}
                        </Link>
                    </div>
                </div>

                <div className="pt-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-[#77736C]">
                    <p>© {new Date().getFullYear()} Event & Wedding Partner Management. All rights reserved.</p>
                    <div className="flex items-center gap-6">
                        <a href="#" className="hover:text-[#DCC9A8] transition-colors">Privacy Policy</a>
                        <a href="#" className="hover:text-[#DCC9A8] transition-colors">Terms of Service</a>
                        <a href="#" className="hover:text-[#DCC9A8] transition-colors">Support</a>
                    </div>
                </div>
            </div>
        </footer>
    );
}
