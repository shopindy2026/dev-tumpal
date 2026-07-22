import { useState } from 'react';
import { Link } from 'react-router-dom';
import { ChevronLeft, Lock, ChevronDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useCart } from '@/lib/cart-context';

const CheckoutPage = () => {
  const { items, subtotal } = useCart();
  const [showOrderSummary, setShowOrderSummary] = useState(false);
  const [coupon, setCoupon] = useState('');
  const [shippingMethod, setShippingMethod] = useState('standard');

  const shipping = subtotal >= 300 ? 0 : 15;
  const total = subtotal + shipping;

  return (
    <div className="min-h-screen flex flex-col lg:flex-row">
      {/* Left: Forms */}
      <div className="flex-1 lg:w-[60%] px-6 lg:px-16 py-8 lg:py-12">
        {/* Logo */}
        <Link to="/" className="font-display text-2xl tracking-tight">MAISON</Link>

        {/* Mobile order summary toggle */}
        <button
          className="lg:hidden w-full flex items-center justify-between py-4 mt-4 border-y border-border"
          onClick={() => setShowOrderSummary(!showOrderSummary)}
        >
          <span className="text-sm font-body flex items-center gap-2">
            Show order summary <ChevronDown className={`w-4 h-4 transition-transform ${showOrderSummary ? 'rotate-180' : ''}`} />
          </span>
          <span className="text-sm font-body font-medium tabular-nums">${total.toFixed(2)}</span>
        </button>

        {showOrderSummary && (
          <div className="lg:hidden py-4 border-b border-border animate-fade-in">
            {items.map(item => (
              <div key={item.product.id} className="flex items-center gap-3 py-2">
                <div className="w-12 h-14 bg-secondary relative">
                  <img src={item.product.image} alt={item.product.title} className="w-full h-full object-cover" />
                  <span className="absolute -top-1.5 -right-1.5 w-5 h-5 bg-foreground text-background text-[10px] flex items-center justify-center font-body rounded-full">{item.quantity}</span>
                </div>
                <div className="flex-1">
                  <p className="text-sm font-body">{item.product.title}</p>
                  <p className="text-xs text-muted-foreground">{item.selectedColor} / {item.selectedSize}</p>
                </div>
                <span className="text-sm font-body tabular-nums">${(item.product.price * item.quantity).toFixed(2)}</span>
              </div>
            ))}
          </div>
        )}

        {/* Express Checkout */}
        <div className="mt-8">
          <p className="text-caps text-center text-muted-foreground mb-4">Express Checkout</p>
          <div className="grid grid-cols-2 gap-3">
            <Button variant="cta" className="bg-foreground">Apple Pay</Button>
            <Button variant="cta" className="bg-foreground">Google Pay</Button>
          </div>
          <div className="flex items-center gap-4 my-8">
            <div className="flex-1 border-t border-border" />
            <span className="text-caps-sm text-muted-foreground">Or continue below</span>
            <div className="flex-1 border-t border-border" />
          </div>
        </div>

        {/* Contact Info */}
        <section className="mb-8">
          <h2 className="text-lg font-display mb-4">Contact</h2>
          <input
            type="email"
            placeholder="Email address"
            className="w-full border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground"
          />
        </section>

        {/* Shipping Address */}
        <section className="mb-8">
          <h2 className="text-lg font-display mb-4">Shipping Address</h2>
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-4">
              <input placeholder="First name" className="border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
              <input placeholder="Last name" className="border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
            </div>
            <input placeholder="Address" className="w-full border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
            <input placeholder="Apartment, suite, etc. (optional)" className="w-full border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
            <div className="grid grid-cols-3 gap-4">
              <input placeholder="City" className="border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
              <input placeholder="State" className="border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
              <input placeholder="ZIP code" className="border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
            </div>
            <input placeholder="Phone (optional)" className="w-full border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
          </div>
        </section>

        {/* Shipping Method */}
        <section className="mb-8">
          <h2 className="text-lg font-display mb-4">Shipping Method</h2>
          <div className="space-y-3">
            {[
              { id: 'standard', label: 'Standard Shipping', time: '5–7 business days', price: subtotal >= 300 ? 'Free' : '$15.00' },
              { id: 'express', label: 'Express Shipping', time: '2–3 business days', price: '$25.00' },
            ].map(method => (
              <label
                key={method.id}
                className={`flex items-center justify-between p-4 border cursor-pointer transition-colors ${
                  shippingMethod === method.id ? 'border-foreground' : 'border-border hover:border-foreground/50'
                }`}
              >
                <div className="flex items-center gap-3">
                  <div className={`w-4 h-4 rounded-full border-2 flex items-center justify-center ${
                    shippingMethod === method.id ? 'border-foreground' : 'border-border'
                  }`}>
                    {shippingMethod === method.id && <div className="w-2 h-2 rounded-full bg-foreground" />}
                  </div>
                  <div>
                    <p className="text-sm font-body font-medium">{method.label}</p>
                    <p className="text-xs text-muted-foreground font-body">{method.time}</p>
                  </div>
                </div>
                <span className="text-sm font-body tabular-nums">{method.price}</span>
                <input type="radio" name="shipping" value={method.id} checked={shippingMethod === method.id} onChange={() => setShippingMethod(method.id)} className="sr-only" />
              </label>
            ))}
          </div>
        </section>

        {/* Payment */}
        <section className="mb-8">
          <h2 className="text-lg font-display mb-4">Payment</h2>
          <div className="border border-border p-4">
            <p className="text-sm text-muted-foreground font-body">Payment fields will be rendered by your payment processor (Stripe, etc.)</p>
            <div className="mt-4 space-y-4">
              <input placeholder="Card number" className="w-full border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
              <div className="grid grid-cols-2 gap-4">
                <input placeholder="MM / YY" className="border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
                <input placeholder="CVC" className="border-b border-border bg-transparent py-3 text-sm font-body outline-none focus:border-foreground transition-colors placeholder:text-muted-foreground" />
              </div>
            </div>
          </div>
        </section>

        {/* Submit */}
        <Button variant="cta" className="w-full gap-2 mb-8">
          <Lock className="w-4 h-4" />
          Complete Order — ${total.toFixed(2)}
        </Button>

        <Link to="/collection" className="flex items-center gap-2 text-sm text-muted-foreground font-body hover:text-foreground transition-colors mb-8">
          <ChevronLeft className="w-4 h-4" /> Return to shop
        </Link>
      </div>

      {/* Right: Order Summary (Desktop) */}
      <div className="hidden lg:block lg:w-[40%] bg-secondary/30 border-l border-border p-12 sticky top-0 h-screen overflow-y-auto">
        <h2 className="text-lg font-display mb-6">Order Summary</h2>

        <div className="space-y-4 pb-6 border-b border-border">
          {items.map(item => (
            <div key={item.product.id} className="flex items-center gap-3">
              <div className="w-16 h-20 bg-secondary relative flex-shrink-0">
                <img src={item.product.image} alt={item.product.title} className="w-full h-full object-cover" />
                <span className="absolute -top-1.5 -right-1.5 w-5 h-5 bg-foreground text-background text-[10px] flex items-center justify-center font-body rounded-full">{item.quantity}</span>
              </div>
              <div className="flex-1 min-w-0">
                <p className="text-sm font-body font-medium truncate">{item.product.title}</p>
                <p className="text-xs text-muted-foreground font-body">{item.selectedColor} / {item.selectedSize}</p>
              </div>
              <span className="text-sm font-body tabular-nums">${(item.product.price * item.quantity).toFixed(2)}</span>
            </div>
          ))}
        </div>

        {/* Coupon */}
        <div className="flex gap-2 py-6 border-b border-border">
          <input
            type="text"
            value={coupon}
            onChange={e => setCoupon(e.target.value)}
            placeholder="Discount code"
            className="flex-1 border border-border bg-background px-3 py-2 text-sm font-body outline-none"
          />
          {coupon && <Button variant="outline" size="sm">Apply</Button>}
        </div>

        <div className="py-6 space-y-3">
          <div className="flex justify-between text-sm font-body">
            <span className="text-muted-foreground">Subtotal</span>
            <span className="tabular-nums">${subtotal.toFixed(2)}</span>
          </div>
          <div className="flex justify-between text-sm font-body">
            <span className="text-muted-foreground">Shipping</span>
            <span className="tabular-nums">{shipping === 0 ? 'Complimentary' : `$${shipping.toFixed(2)}`}</span>
          </div>
          <div className="flex justify-between text-sm font-body pt-3 border-t border-border font-medium">
            <span>Total</span>
            <span className="tabular-nums">${total.toFixed(2)}</span>
          </div>
        </div>
      </div>
    </div>
  );
};

export default CheckoutPage;
