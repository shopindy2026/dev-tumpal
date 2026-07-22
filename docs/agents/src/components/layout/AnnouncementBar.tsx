import { X } from 'lucide-react';
import { useState } from 'react';

const AnnouncementBar = () => {
  const [visible, setVisible] = useState(true);
  if (!visible) return null;

  return (
    <div className="h-10 bg-announcement flex items-center justify-center relative">
      <p className="text-caps text-announcement-foreground tracking-widest">
        Complimentary global shipping on orders over $300
      </p>
      <button
        onClick={() => setVisible(false)}
        className="absolute right-4 text-announcement-foreground/60 hover:text-announcement-foreground transition-colors"
        aria-label="Dismiss"
      >
        <X className="w-3.5 h-3.5" />
      </button>
    </div>
  );
};

export default AnnouncementBar;
