import product1 from '@/assets/product-1.jpg';
import product2 from '@/assets/product-2.jpg';
import product3 from '@/assets/product-3.jpg';
import product4 from '@/assets/product-4.jpg';
import product5 from '@/assets/product-5.jpg';
import product6 from '@/assets/product-6.jpg';

export interface Product {
  id: string;
  title: string;
  price: number;
  comparePrice?: number;
  image: string;
  images: string[];
  colors: { name: string; value: string }[];
  sizes: { label: string; available: boolean }[];
  category: string;
  description: string;
  material: string;
  fit: string;
  care: string;
}

export const products: Product[] = [
  {
    id: 'structured-wool-blazer',
    title: 'Structured Wool Blazer',
    price: 480,
    image: product1,
    images: [product1, product1, product1],
    colors: [
      { name: 'Charcoal', value: '#3a3a3a' },
      { name: 'Navy', value: '#1a1a3a' },
      { name: 'Black', value: '#111111' },
    ],
    sizes: [
      { label: 'XS', available: true },
      { label: 'S', available: true },
      { label: 'M', available: true },
      { label: 'L', available: true },
      { label: 'XL', available: false },
    ],
    category: 'Outerwear',
    description: 'A meticulously tailored blazer in premium Italian wool. Structured shoulders with a modern slim silhouette.',
    material: '100% Italian Virgin Wool. Cupro lining.',
    fit: 'Slim fit. Model wears size M.',
    care: 'Dry clean only. Store on padded hanger.',
  },
  {
    id: 'cashmere-turtleneck',
    title: 'Cashmere Turtleneck',
    price: 320,
    image: product2,
    images: [product2, product2, product2],
    colors: [
      { name: 'Cream', value: '#f5eed6' },
      { name: 'Camel', value: '#c4956a' },
      { name: 'Black', value: '#111111' },
    ],
    sizes: [
      { label: 'XS', available: true },
      { label: 'S', available: true },
      { label: 'M', available: true },
      { label: 'L', available: true },
      { label: 'XL', available: true },
    ],
    category: 'Knitwear',
    description: 'Luxurious Grade-A Mongolian cashmere turtleneck. A timeless essential for the modern wardrobe.',
    material: '100% Grade-A Mongolian Cashmere.',
    fit: 'Regular fit. Model wears size S.',
    care: 'Hand wash cold. Lay flat to dry.',
  },
  {
    id: 'tailored-trousers',
    title: 'Tailored Wool Trousers',
    price: 290,
    image: product3,
    images: [product3, product3, product3],
    colors: [
      { name: 'Black', value: '#111111' },
      { name: 'Charcoal', value: '#3a3a3a' },
    ],
    sizes: [
      { label: '28', available: true },
      { label: '30', available: true },
      { label: '32', available: true },
      { label: '34', available: true },
      { label: '36', available: false },
    ],
    category: 'Trousers',
    description: 'Impeccably tailored trousers in a refined wool blend. Clean lines with a contemporary tapered leg.',
    material: '98% Wool, 2% Elastane.',
    fit: 'Slim tapered. Model wears size 30.',
    care: 'Dry clean recommended.',
  },
  {
    id: 'wool-overcoat',
    title: 'Camel Wool Overcoat',
    price: 680,
    image: product4,
    images: [product4, product4, product4],
    colors: [
      { name: 'Camel', value: '#c4956a' },
      { name: 'Black', value: '#111111' },
    ],
    sizes: [
      { label: 'S', available: true },
      { label: 'M', available: true },
      { label: 'L', available: true },
      { label: 'XL', available: true },
    ],
    category: 'Outerwear',
    description: 'A statement overcoat in rich camel wool. Double-breasted with horn buttons and a generous collar.',
    material: '100% Virgin Wool. Viscose lining.',
    fit: 'Relaxed fit. Model wears size M.',
    care: 'Dry clean only.',
  },
  {
    id: 'knit-cardigan',
    title: 'Ribbed Knit Cardigan',
    price: 260,
    image: product5,
    images: [product5, product5, product5],
    colors: [
      { name: 'Olive', value: '#5a6b2a' },
      { name: 'Cream', value: '#f5eed6' },
      { name: 'Navy', value: '#1a1a3a' },
    ],
    sizes: [
      { label: 'S', available: true },
      { label: 'M', available: true },
      { label: 'L', available: false },
      { label: 'XL', available: true },
    ],
    category: 'Knitwear',
    description: 'A richly textured ribbed cardigan in premium merino wool. Relaxed silhouette with patch pockets.',
    material: '100% Extra Fine Merino Wool.',
    fit: 'Relaxed fit. Model wears size M.',
    care: 'Hand wash cold. Reshape and dry flat.',
  },
  {
    id: 'silk-blouse',
    title: 'Silk Evening Blouse',
    price: 380,
    image: product6,
    images: [product6, product6, product6],
    colors: [
      { name: 'Navy', value: '#1a1a3a' },
      { name: 'Ivory', value: '#fffff0' },
      { name: 'Black', value: '#111111' },
    ],
    sizes: [
      { label: 'XS', available: true },
      { label: 'S', available: true },
      { label: 'M', available: true },
      { label: 'L', available: true },
    ],
    category: 'Tops',
    description: 'An exquisite silk blouse with sculptural puff sleeves. Fluid drape with a concealed button placket.',
    material: '100% Mulberry Silk.',
    fit: 'Relaxed fit. Model wears size S.',
    care: 'Dry clean only.',
  },
];

export interface CartItem {
  product: Product;
  quantity: number;
  selectedColor: string;
  selectedSize: string;
}
