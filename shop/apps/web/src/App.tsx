import { lazy, Suspense } from 'react';
import { Route, Routes } from 'react-router-dom';
import { Layout, ScrollToTop } from './components/Layout';
import { AuthLayout } from './components/AuthLayout';
import { PageLoader } from './components/ui';
import { PosChat } from './components/PosChat';
import Home from './pages/Home';

const Products = lazy(() => import('./pages/Products'));
const Categories = lazy(() => import('./pages/Categories'));
const Brands = lazy(() => import('./pages/Brands'));
const ProductDetail = lazy(() => import('./pages/ProductDetail'));
const Cart = lazy(() => import('./pages/Cart'));
const Checkout = lazy(() => import('./pages/Checkout'));
const OrderConfirmation = lazy(() => import('./pages/OrderConfirmation'));
const TrackOrder = lazy(() => import('./pages/TrackOrder'));
const About = lazy(() => import('./pages/About'));
const Contact = lazy(() => import('./pages/Contact'));
const NotFound = lazy(() => import('./pages/NotFound'));
const ProductRef = lazy(() => import('./pages/ProductRef'));
const Login = lazy(() => import('./pages/Auth').then((m) => ({ default: m.Login })));
const Register = lazy(() => import('./pages/Auth').then((m) => ({ default: m.Register })));
const ForgotPassword = lazy(() => import('./pages/Auth').then((m) => ({ default: m.ForgotPassword })));
const account = () => import('./pages/account/Account');
const RequireAuth = lazy(() => account().then((m) => ({ default: m.RequireAuth })));
const AccountLayout = lazy(() => account().then((m) => ({ default: m.AccountLayout })));
const Profile = lazy(() => account().then((m) => ({ default: m.Profile })));
const MyOrders = lazy(() => account().then((m) => ({ default: m.MyOrders })));
const MyOrder = lazy(() => account().then((m) => ({ default: m.MyOrder })));
const MyWishlist = lazy(() => account().then((m) => ({ default: m.MyWishlist })));
const Security = lazy(() => account().then((m) => ({ default: m.Security })));
const AdminApp = lazy(() => import('./admin/AdminApp'));

export default function App() {
  return (
    <>
      <ScrollToTop />
      <PosChat />
      <Suspense fallback={<PageLoader />}>
        <Routes>
          <Route
            path="/admin/*"
            element={
              <RequireAuth admin>
                <AdminApp />
              </RequireAuth>
            }
          />
          <Route element={<AuthLayout />}>
            <Route path="connexion" element={<Login />} />
            <Route path="inscription" element={<Register />} />
            <Route path="mot-de-passe-oublie" element={<ForgotPassword />} />
          </Route>
          <Route element={<Layout />}>
            <Route index element={<Home />} />
            <Route path="produits" element={<Products />} />
            <Route path="categories" element={<Categories />} />
            <Route path="categories/:slug" element={<Products />} />
            <Route path="marques" element={<Brands />} />
            <Route path="produit/:slug" element={<ProductDetail />} />
            <Route path="ref/:sku" element={<ProductRef />} />
            <Route path="panier" element={<Cart />} />
            <Route path="commande" element={<Checkout />} />
            <Route path="commande/confirmation/:number" element={<OrderConfirmation />} />
            <Route path="suivi" element={<TrackOrder />} />
            <Route path="a-propos" element={<About />} />
            <Route path="contact" element={<Contact />} />
            <Route
              path="compte"
              element={
                <RequireAuth>
                  <AccountLayout />
                </RequireAuth>
              }
            >
              <Route index element={<Profile />} />
              <Route path="commandes" element={<MyOrders />} />
              <Route path="commandes/:number" element={<MyOrder />} />
              <Route path="favoris" element={<MyWishlist />} />
              <Route path="securite" element={<Security />} />
            </Route>
            <Route path="*" element={<NotFound />} />
          </Route>
        </Routes>
      </Suspense>
    </>
  );
}
