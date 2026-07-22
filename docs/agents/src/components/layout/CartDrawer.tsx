import { X, Minus, Plus, Lock } from 'lucide-react';
import { useCart } from '@/lib/cart-context';
import { Button } from '@/components/ui/button';
import { Link } from 'react-router-dom';
import { useState } from 'react';

const CartDrawer = () => {
  const { items, isOpen, setIsOpen, removeItem, updateQuantity, subtotal } = useCart();
  const [coupon, setCoupon] = useState('');

  if (!isOpen) return null;

  return (
    <>
      {/* Backdrop */}
      <div className="fixed inset-0 z-50 bg-foreground/20" onClick={() => setIsOpen(false)} />

      {/* Drawer */}
      <div className="fixed right-0 top-0 bottom-0 z-50 w-full max-w-[450px] bg-background border-l border-border animate-slide-in-right flex flex-col">
        {/* Header */}
        <div className="flex items-center justify-between px-6 h-16 border-b border-border">
          <h2 className="text-caps font-body font-medium">Cart ({items.length})</h2>
          <button onClick={() => setIsOpen(false)} className="hover:opacity-60 transition-opacity" aria-label="Close cart">
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Items */}
        <div className="flex-1 overflow-y-auto px-6">
          {items.length === 0 ? (
            <div className="flex flex-col items-center justify-center h-full text-center">
              <p className="text-muted-foreground text-sm mb-4">Your cart is empty</p>
              <Button variant="editorial" onClick={() => setIsOpen(false)}>Continue Shopping</Button>
            </div>
          ) : (
            items.map(item => (
              <div key={item.product.id} className="flex gap-4 py-6 border-b border-border">
                <img src={item.product.image} alt={item.product.title} className="w-24 h-32 object-cover bg-secondary" />
                <div className="flex-1 flex flex-col">
                  <div className="flex justify-between">
                    <div>
                      <h3 className="text-sm font-medium font-body">{item.product.title}</h3>
                      <p className="text-xs text-muted-foreground mt-1">{item.selectedColor} / {item.selectedSize}</p>
                    </div>
                    <button onClick={() => removeItem(item.product.id)} className="text-muted-foreground hover:text-foreground transition-colors" aria-label="Remove">
                      <X className="w-4 h-4" />
                    </button>
                  </div>
                  <div className="mt-auto flex items-center justify-between">
                    <div className="flex items-center border border-border">
                      <button
                        onClick={() => updateQuantity(item.product.id, item.quantity - 1)}
                        className="w-8 h-8 flex items-center justify-center hover:bg-secondary transition-colors"
                        aria-label="Decrease"
                      >
                        <Minus className="w-3 h-3" />
                      </button>
                      <span className="w-8 h-8 flex items-center justify-center text-sm font-body tabular-nums">{item.quantity}</span>
                      <button
                        onClick={() => updateQuantity(item.product.id, item.quantity + 1)}
                        className="w-8 h-8 flex items-center justify-center hover:bg-secondary transition-colors"
                        aria-label="Increase"
                      >
                        <Plus className="w-3 h-3" />
                      </button>
                    </div>
                    <span className="text-sm font-body tabular-nums">${(item.product.price * item.quantity).toFixed(2)}</span>
                  </div>
                </div>
              </div>
            ))
          )}
        </div>

        {/* Summary */}
        {items.length > 0 && (
          <div className="border-t border-border">
            <div className="bg-secondary/50 px-6 py-6 space-y-3">
              {/* Coupon */}
              <div className="flex gap-2">
                <input
                  type="text"
                  value={coupon}
                  onChange={e => setCoupon(e.target.value)}
                  placeholder="Discount code"
                  className="flex-1 bg-background border border-border px-3 py-2 text-sm outline-none font-body"
                />
                {coupon && (
                  <Button variant="outline" size="sm">Apply</Button>
                )}
              </div>
              <div className="flex justify-between text-sm font-body">
                <span className="text-muted-foreground">Subtotal</span>
                <span className="tabular-nums">${subtotal.toFixed(2)}</span>
              </div>
              <div className="flex justify-between text-sm font-body">
                <span className="text-muted-foreground">Shipping</span>
                <span className="text-muted-foreground">{subtotal >= 300 ? 'Complimentary' : 'Calculated at checkout'}</span>
              </div>
            </div>
            <div className="px-6 py-6 space-y-3">
              <Link to="/checkout" onClick={() => setIsOpen(false)}>
                <Button variant="cta" className="w-full gap-2">
                  <Lock className="w-4 h-4" />
                  Secure Checkout
                </Button>
              </Link>
            </div>
          </div>
        )}
      </div>
    </>
  );
};

export default CartDrawer;
