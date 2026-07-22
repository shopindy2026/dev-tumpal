import { Search, User, ShoppingBag, Menu, X } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useCart } from '@/lib/cart-context';
import { useState, useEffect } from 'react';

const Header = () => {
  const { totalItems, setIsOpen } = useCart();
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const [scrolled, setScrolled] = useState(false);
  const [visible, setVisible] = useState(true);
  const [lastScrollY, setLastScrollY] = useState(0);

  useEffect(() => {
    const handleScroll = () => {
      const currentY = window.scrollY;
      setScrolled(currentY > 50);
      setVisible(currentY < lastScrollY || currentY < 100);
      setLastScrollY(currentY);
    };
    window.addEventListener('scroll', handleScroll, { passive: true });
    return () => window.removeEventListener('scroll', handleScroll);
  }, [lastScrollY]);

  return (
    <>
      <header
        className={`fixed top-0 left-0 right-0 z-50 transition-all duration-300 brand-curve ${
          visible ? 'translate-y-0' : '-translate-y-full'
        } ${scrolled ? 'bg-background/80 backdrop-blur-md border-b border-border' : 'bg-background'}`}
      >
        <div className="container flex items-center justify-between h-16 lg:h-20">
          {/* Mobile menu toggle */}
          <button
            className="lg:hidden p-2 -ml-2"
            onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
            aria-label="Menu"
          >
            {mobileMenuOpen ? <X className="w-5 h-5" /> : <Menu className="w-5 h-5" />}
          </button>

          {/* Nav left */}
          <nav className="hidden lg:flex items-center gap-8">
            <Link to="/collection" className="text-caps hover:opacity-60 transition-opacity">New Arrivals</Link>
            <Link to="/collection" className="text-caps hover:opacity-60 transition-opacity">Women</Link>
            <Link to="/collection" className="text-caps hover:opacity-60 transition-opacity">Men</Link>
            <Link to="/collection" className="text-caps hover:opacity-60 transition-opacity">Accessories</Link>
          </nav>

          {/* Logo */}
          <Link to="/" className="font-display text-2xl lg:text-3xl tracking-tight absolute left-1/2 -translate-x-1/2">
            MAISON
          </Link>

          {/* Right icons */}
          <div className="flex items-center gap-4">
            <button className="hidden lg:block hover:opacity-60 transition-opacity" aria-label="Search">
              <Search className="w-5 h-5" />
            </button>
            <button className="hidden lg:block hover:opacity-60 transition-opacity" aria-label="Account">
              <User className="w-5 h-5" />
            </button>
            <button
              className="relative hover:opacity-60 transition-opacity"
              onClick={() => setIsOpen(true)}
              aria-label="Cart"
            >
              <ShoppingBag className="w-5 h-5" />
              {totalItems > 0 && (
                <span className="absolute -top-1.5 -right-1.5 w-4 h-4 bg-foreground text-background text-[9px] flex items-center justify-center font-body">
                  {totalItems}
                </span>
              )}
            </button>
          </div>
        </div>
      </header>

      {/* Mobile menu overlay */}
      {mobileMenuOpen && (
        <div className="fixed inset-0 z-40 bg-background pt-16 animate-fade-in lg:hidden">
          <nav className="flex flex-col items-center gap-8 pt-12">
            <Link to="/collection" onClick={() => setMobileMenuOpen(false)} className="font-display text-3xl">New Arrivals</Link>
            <Link to="/collection" onClick={() => setMobileMenuOpen(false)} className="font-display text-3xl">Women</Link>
            <Link to="/collection" onClick={() => setMobileMenuOpen(false)} className="font-display text-3xl">Men</Link>
            <Link to="/collection" onClick={() => setMobileMenuOpen(false)} className="font-display text-3xl">Accessories</Link>
          </nav>
        </div>
      )}
    </>
  );
};

export default Header;
