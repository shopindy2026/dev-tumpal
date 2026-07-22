import { ReactNode, useEffect, useState } from "react";
import { router, usePage } from "@inertiajs/react";
import { Loader2 } from "lucide-react";

interface AuthSliderLayoutProps {
  children: ReactNode;
  mode: "login" | "register";
}

export function AuthSliderLayout({ children, mode }: AuthSliderLayoutProps) {
  const { props } = usePage<any>();
  const brandName = props.platformTheme?.brand?.name || "Shopindy";
  const theme = props.platformTheme?.theme;

  // isSignUp controls the visual position of the slider overlay.
  const [isSignUp, setIsSignUp] = useState(mode === "register");
  const [isNavigating, setIsNavigating] = useState(false);

  useEffect(() => {
    // When the mode prop changes (meaning Inertia navigation finished),
    // sync our visual state and turn off navigating flag.
    setIsSignUp(mode === "register");
    setIsNavigating(false);
  }, [mode]);

  const handleToggle = (targetMode: "login" | "register") => {
    if (mode === targetMode || isNavigating) return;
    
    setIsNavigating(true);
    // Start visual animation immediately
    setIsSignUp(targetMode === "register");
    
    // Trigger Inertia navigation
    router.visit(targetMode === "login" ? "/merchant/login" : "/merchant/register", {
      preserveState: true,
      preserveScroll: true,
      onFinish: () => setIsNavigating(false),
    });
  };

  const themeStyle = theme ? {
    "--primary": theme.primaryColor,
    "--primary-foreground": theme.primaryForegroundColor,
    "--ring": theme.primaryGlowColor,
    "--accent": theme.accentColor,
    "--accent-foreground": theme.accentForegroundColor,
  } as React.CSSProperties : {};

  return (
    <div data-platform-theme="shopindy-platform" style={themeStyle}>
      <div className="flex min-h-screen items-center justify-center bg-white font-sans text-gray-900 overflow-hidden">
        <div className="relative w-full h-screen overflow-hidden flex">
          
          {/* Form Container */}
        <div 
          className={`absolute top-0 left-0 h-full w-full md:w-1/2 flex flex-col p-8 sm:p-12 bg-white transition-all duration-700 ease-in-out z-10 ${
            isSignUp ? "translate-x-full opacity-100" : "translate-x-0 opacity-100"
          }`}
        >
           {/* Form Scroll Area */}
           <div className="flex-1 w-full flex flex-col overflow-y-auto overflow-x-hidden no-scrollbar pr-2 pb-6">
             {children}
           </div>
        </div>

        {/* Overlay Container */}
        <div 
          className={`hidden md:block absolute top-0 left-1/2 w-1/2 h-full overflow-hidden z-50 pointer-events-none transition-transform duration-700 ease-in-out ${
            isSignUp ? "-translate-x-full" : "translate-x-0"
          }`}
        >
          {/* Inner Background that slides the opposite way to stay anchored */}
          <div 
            className={`bg-[#0d3b8e] relative -left-full h-full w-[200%] pointer-events-auto transition-transform duration-700 ease-in-out ${
              isSignUp ? "translate-x-1/2" : "translate-x-0"
            }`}
          >
            <div className="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_color-mix(in_oklab,_var(--accent)_45%,_transparent),_transparent_60%)] pointer-events-none" />
            <div className="absolute -bottom-32 -left-20 size-96 rounded-full bg-accent/20 blur-3xl pointer-events-none" />
            <div className="absolute -top-32 right-1/2 size-96 rounded-full bg-accent/20 blur-3xl pointer-events-none" />
            {/* Overlay Left Content (Visible when Sign Up is active, meaning user is on Register form) */}
            <div className={`absolute w-1/2 h-full flex flex-col items-center justify-center p-12 text-center text-white left-0 transition-opacity duration-700 ${isSignUp ? "opacity-100" : "opacity-0"}`}>
              <div className="text-sm font-medium uppercase tracking-[0.2em] text-blue-200 mb-8">
                Masuk Merchant
              </div>
              <h2 className="max-w-md text-4xl font-bold leading-tight mb-8">Kelola toko online Anda dari satu dashboard.</h2>
              <div className="mb-12 inline-block text-left">
                <ul className="space-y-4">
                  <li className="flex items-start gap-3 text-base text-white/90">
                    <span className="mt-2 size-1.5 shrink-0 rounded-full bg-blue-300" />
                    Pantau penjualan dan performa toko secara real-time
                  </li>
                  <li className="flex items-start gap-3 text-base text-white/90">
                    <span className="mt-2 size-1.5 shrink-0 rounded-full bg-blue-300" />
                    Kelola pesanan dan inventaris dari satu tempat
                  </li>
                </ul>
              </div>
              <div>
                <button
                  onClick={() => handleToggle("login")}
                  className="border-2 border-white rounded-full px-12 py-3 font-bold uppercase tracking-wider hover:bg-white hover:text-[#0d3b8e] transition-colors flex items-center gap-2"
                  disabled={isNavigating}
                >
                  {isNavigating && mode === "register" ? <Loader2 className="animate-spin size-5" /> : null}
                  Masuk Sekarang
                </button>
              </div>
            </div>

            {/* Overlay Right Content (Visible when Sign In is active, meaning user is on Login form) */}
            <div className={`absolute w-1/2 h-full flex flex-col items-center justify-center p-12 text-center text-white right-0 transition-opacity duration-700 ${!isSignUp ? "opacity-100" : "opacity-0"}`}>
              <div className="text-sm font-medium uppercase tracking-[0.2em] text-blue-200 mb-8">
                Daftar Merchant
              </div>
              <h2 className="max-w-md text-4xl font-bold leading-tight mb-8">Bangun toko online yang siap bersaing, hari ini.</h2>
              <div className="mb-12 inline-block text-left">
                <ul className="space-y-4">
                  <li className="flex items-start gap-3 text-base text-white/90">
                    <span className="mt-2 size-1.5 shrink-0 rounded-full bg-blue-300" />
                    Tema storefront siap pakai untuk UMKM Indonesia
                  </li>
                  <li className="flex items-start gap-3 text-base text-white/90">
                    <span className="mt-2 size-1.5 shrink-0 rounded-full bg-blue-300" />
                    Checkout & pembayaran lokal (QRIS, VA, e-wallet)
                  </li>
                  <li className="flex items-start gap-3 text-base text-white/90">
                    <span className="mt-2 size-1.5 shrink-0 rounded-full bg-blue-300" />
                    Integrasi kurir & manajemen pesanan otomatis
                  </li>
                </ul>
              </div>
              <div>
                <button
                  onClick={() => handleToggle("register")}
                  className="border-2 border-white rounded-full px-12 py-3 font-bold uppercase tracking-wider hover:bg-white hover:text-[#0d3b8e] transition-colors flex items-center gap-2"
                  disabled={isNavigating}
                >
                  {isNavigating && mode === "login" ? <Loader2 className="animate-spin size-5" /> : null}
                  Daftar Sekarang
                </button>
              </div>
            </div>
          </div>
        </div>
        </div>
      </div>
    </div>
  );
}
