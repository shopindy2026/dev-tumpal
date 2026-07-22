export type IconName = 'search' | 'user' | 'bag' | 'menu' | 'x' | 'check' | 'sliders' | 'chevronDown' | 'chevronLeft' | 'chevronRight' | 'minus' | 'plus' | 'lock' | 'leaf' | 'refresh' | 'truck' | 'shield';

interface IconProps {
  name: IconName;
  className?: string;
}

const paths: Record<IconName, string[]> = {
  search: ['M21 21l-4.35-4.35', 'M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z'],
  user: ['M20 21a8 8 0 0 0-16 0', 'M12 13a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z'],
  bag: ['M6 7h12l1 14H5L6 7Z', 'M9 7a3 3 0 0 1 6 0'],
  menu: ['M4 7h16', 'M4 12h16', 'M4 17h16'],
  x: ['M18 6 6 18', 'M6 6l12 12'],
  check: ['m5 12 4 4L19 6'],
  sliders: ['M4 21v-7', 'M4 10V3', 'M12 21v-9', 'M12 8V3', 'M20 21v-5', 'M20 12V3', 'M2 14h4', 'M10 8h4', 'M18 16h4'],
  chevronDown: ['m6 9 6 6 6-6'],
  chevronLeft: ['m15 18-6-6 6-6'],
  chevronRight: ['m9 18 6-6-6-6'],
  minus: ['M5 12h14'],
  plus: ['M12 5v14', 'M5 12h14'],
  lock: ['M6 10h12v11H6V10Z', 'M8 10V7a4 4 0 0 1 8 0v3'],
  leaf: ['M5 19c8 0 14-6 14-14-8 0-14 6-14 14Z', 'M5 19c3-5 7-8 14-14'],
  refresh: ['M3 12a9 9 0 0 1 15.1-6.6L21 8', 'M21 3v5h-5', 'M21 12a9 9 0 0 1-15.1 6.6L3 16', 'M3 21v-5h5'],
  truck: ['M3 7h11v10H3V7Z', 'M14 11h4l3 3v3h-7v-6Z', 'M7 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z', 'M18 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z'],
  shield: ['M12 3 20 6v6c0 5-3.4 8.2-8 9-4.6-.8-8-4-8-9V6l8-3Z'],
};

export function Icon({ name, className = 'h-5 w-5' }: IconProps) {
  return (
    <svg className={className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      {paths[name].map((path) => <path key={path} d={path} />)}
    </svg>
  );
}
