import Home from './pages/Home';
import PageShow from './pages/PageShow';
import CollectionShow from './pages/CollectionShow';
import ProductShow from './pages/ProductShow';
import CartShow from './pages/CartShow';
import CheckoutShow from './pages/CheckoutShow';
import CustomerLogin from './pages/CustomerLogin';
import CustomerRegister from './pages/CustomerRegister';
import CustomerForgotPassword from './pages/CustomerForgotPassword';
import CustomerResetPassword from './pages/CustomerResetPassword';
import OrderTrack from './pages/OrderTrack';
import OrderStatus from './pages/OrderStatus';
import AccountDashboard from './pages/AccountDashboard';
import AccountOrders from './pages/AccountOrders';
import AccountOrderShow from './pages/AccountOrderShow';
import StorefrontStatus from './pages/StorefrontStatus';
import ThemeLayout from './layout/ThemeLayout';
import type { ThemeHouse } from '../../shared/types/theme';

const beautySkincareTheme: ThemeHouse = {
  key: 'beauty-skincare',
  Layout: ThemeLayout,
  pages: {
    Home,
    PageShow,
    CollectionShow,
    ProductShow,
    CartShow,
    CheckoutShow,
    CustomerLogin,
    CustomerRegister,
    CustomerForgotPassword,
    CustomerResetPassword,
    OrderTrack,
    OrderStatus,
    AccountDashboard,
    AccountOrders,
    AccountOrderShow,
    StorefrontStatus,
  },
};

export default beautySkincareTheme;
