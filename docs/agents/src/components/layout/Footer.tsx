import { Link } from 'react-router-dom';

const Footer = () => {
  return (
    <footer className="border-t border-border">
      <div className="container py-16 lg:py-24">
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-8 lg:gap-12">
          <div>
            <h4 className="text-caps font-body font-medium mb-6">Shop</h4>
            <ul className="space-y-3">
              {['New Arrivals', 'Women', 'Men', 'Accessories', 'The Archive'].map(item => (
                <li key={item}>
                  <Link to="/collection" className="text-sm text-muted-foreground hover:text-foreground transition-colors">{item}</Link>
                </li>
              ))}
            </ul>
          </div>
          <div>
            <h4 className="text-caps font-body font-medium mb-6">Company</h4>
            <ul className="space-y-3">
              {['Our Story', 'Sustainability', 'Careers', 'Press'].map(item => (
                <li key={item}>
                  <Link to="/" className="text-sm text-muted-foreground hover:text-foreground transition-colors">{item}</Link>
                </li>
              ))}
            </ul>
          </div>
          <div>
            <h4 className="text-caps font-body font-medium mb-6">Support</h4>
            <ul className="space-y-3">
              {['Contact Us', 'Shipping & Returns', 'Size Guide', 'FAQ'].map(item => (
                <li key={item}>
                  <Link to="/" className="text-sm text-muted-foreground hover:text-foreground transition-colors">{item}</Link>
                </li>
              ))}
            </ul>
          </div>
          <div>
            <h4 className="text-caps font-body font-medium mb-6">Newsletter</h4>
            <p className="text-sm text-muted-foreground mb-4">Receive updates on new collections and exclusive events.</p>
            <div className="flex border-b border-foreground">
              <input
                type="email"
                placeholder="Email address"
                className="flex-1 bg-transparent py-2 text-sm outline-none placeholder:text-muted-foreground font-body"
              />
              <button className="text-caps px-2 py-2 hover:opacity-60 transition-opacity">Subscribe</button>
            </div>
          </div>
        </div>

        <div className="mt-16 pt-8 border-t border-border flex flex-col lg:flex-row items-center justify-between gap-4">
          <p className="text-caps-sm text-muted-foreground">© 2026 Maison. All rights reserved.</p>
          <div className="flex items-center gap-6">
            {['Privacy Policy', 'Terms of Service', 'Cookie Policy'].map(item => (
              <Link key={item} to="/" className="text-caps-sm text-muted-foreground hover:text-foreground transition-colors">{item}</Link>
            ))}
          </div>
        </div>
      </div>
    </footer>
  );
};

export default Footer;
