import type { L10n } from '@/i18n';

export interface Category {
  id: number;
  slug: string;
  name: L10n;
  description: L10n;
  image: string | null;
  imageKey: string | null;
  sortOrder: number;
  isActive: boolean;
  productCount?: number;
}

export interface Brand {
  id: number;
  slug: string;
  name: string;
  logo: string | null;
  logoKey: string | null;
  country: string | null;
  website: string | null;
  sortOrder: number;
  isActive: boolean;
  productCount?: number;
}

export interface Spec {
  label: L10n;
  value: string;
}

export interface Product {
  id: number;
  slug: string;
  sku: string;
  name: L10n;
  short: L10n;
  description: L10n;
  specs: Spec[];
  price: number;
  compareAtPrice: number | null;
  stock: number;
  unit: string | null;
  image: string | null;
  imageKey: string | null;
  images: string[];
  badge: 'top' | 'new' | 'promo' | null;
  isFeatured: boolean;
  isActive: boolean;
  /** Content maintained from the H Dental POS (changes made here are replaced at the next POS update). */
  posManaged?: boolean;
  rating: number;
  reviewCount: number;
  salesCount: number;
  category: { id: number; slug: string; name: L10n } | null;
  brand: { id: number; slug: string; name: string } | null;
  createdAt: string;
  updatedAt: string;
}

export interface Review {
  id: number;
  rating: number;
  comment: string | null;
  createdAt: string;
  author: string;
}

export interface ProductDetail extends Product {
  related: Product[];
  reviews: Review[];
}

export interface Paginated<T> {
  items: T[];
  total: number;
  page: number;
  limit: number;
  pages: number;
}

export interface ProductList extends Paginated<Product> {
  priceRange: { min: number; max: number };
}

export interface User {
  id: number;
  email: string;
  fullName: string;
  phone: string | null;
  company: string | null;
  role: 'customer' | 'admin';
  wilaya: string | null;
  commune: string | null;
  address: string | null;
  createdAt: string;
}

export type OrderStatus = 'pending' | 'confirmed' | 'processing' | 'shipped' | 'delivered' | 'cancelled';
export const ORDER_STATUSES: OrderStatus[] = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'];

export interface Order {
  id: number;
  number: string;
  status: OrderStatus;
  customer: { fullName: string; email: string | null; phone: string; company: string | null };
  shipping: { country: string; wilaya: string; commune: string | null; address: string };
  paymentMethod: 'cod' | 'bank_transfer';
  notes: string | null;
  subtotal: number;
  shippingFee: number;
  total: number;
  itemCount: number;
  userId: number | null;
  locale: string;
  createdAt: string;
  updatedAt: string;
  items: {
    id: number;
    productId: number | null;
    slug: string | null;
    sku: string;
    name: string;
    image: string | null;
    unitPrice: number;
    quantity: number;
    lineTotal: number;
  }[];
  events: { status: OrderStatus; note: string | null; createdAt: string }[];
}

export interface Quote {
  lines: {
    productId: number;
    sku: string;
    slug: string;
    name: L10n;
    image: string | null;
    unitPrice: number;
    quantity: number;
    stock: number;
    lineTotal: number;
  }[];
  issues: { productId: number; code: 'UNAVAILABLE' | 'INSUFFICIENT_STOCK'; available: number }[];
  subtotal: number;
  shippingFee: number;
  total: number;
}

export type PublicSettings = Record<
  | 'shipping_fee'
  | 'free_shipping_threshold'
  | 'international_shipping_fee'
  | 'contact_phone'
  | 'contact_email'
  | 'contact_address'
  | 'bank_details'
  | 'facebook_url'
  | 'instagram_url'
  | 'youtube_url'
  | 'show_prices'
  | 'password_reset',
  string
>;
