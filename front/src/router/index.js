import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

import Home from '../views/Home.vue'
import Login from '../views/auth/Login.vue'
import Register from '../views/auth/Register.vue'
import Dashboard from '../views/Dashboard.vue'
import Profile from '../views/Profile.vue'
import UserProfile from '../views/UserProfile.vue'
import Messenger from '../views/Messenger.vue'
import AdminDashboard from '../views/AdminDashboard.vue'
import MentorApplicationForm from '../views/mentor/ApplicationForm.vue'
import FreelancerApplicationForm from '../views/freelancer/ApplicationForm.vue'
import Orders from '../views/freelancer/Orders.vue'
import Catalog from '../views/Catalog.vue'
import Mentors from '../views/Mentors.vue'
import MyOrders from '../views/mentor/MyOrders.vue'
import Payments from '../views/Payments.vue'
import PrivacyPolicy from '../views/PrivacyPolicy.vue'

const routes = [
  {
    path: '/',
    name: 'Home',
    component: Home,
    meta: { fullWidth: true },
  },
  {
    path: '/login',
    name: 'Login',
    component: Login,
    meta: { noNavbar: true },
  },
  {
    path: '/register',
    name: 'Register',
    component: Register,
    meta: { noNavbar: true },
  },
  {
    path: '/dashboard',
    name: 'Dashboard',
    component: Dashboard,
    meta: { requiresAuth: true, moderatorOnly: true, noNavbar: true },
  },
  {
    path: '/admin',
    name: 'AdminDashboard',
    component: AdminDashboard,
    meta: { requiresAuth: true, adminOnly: true, noNavbar: true },
  },
  {
    path: '/profile',
    name: 'Profile',
    component: Profile,
    meta: { requiresAuth: true },
  },
  {
    path: '/user/:userId',
    name: 'UserProfile',
    component: UserProfile,
    meta: { requiresAuth: true },
  },
  {
    path: '/messenger',
    name: 'Messenger',
    component: Messenger,
    meta: { requiresAuth: true, fullWidth: true },
  },
  {
    path: '/mentor/apply',
    name: 'MentorApplicationForm',
    component: MentorApplicationForm,
    meta: { requiresAuth: true },
  },
  {
    path: '/freelancer/apply',
    name: 'FreelancerApplicationForm',
    component: FreelancerApplicationForm,
    meta: { requiresAuth: true },
  },
  {
    path: '/orders',
    name: 'Orders',
    component: Orders,
    meta: { requiresAuth: true },
  },
  {
    path: '/catalog',
    name: 'Catalog',
    component: Catalog,
    meta: { requiresAuth: true },
  },
  {
    path: '/mentors',
    name: 'Mentors',
    component: Mentors,
    meta: { requiresAuth: true },
  },
  {
    path: '/my-orders',
    name: 'MyOrders',
    component: MyOrders,
    meta: { requiresAuth: true },
  },
  {
    path: '/payments',
    name: 'Payments',
    component: Payments,
    meta: { requiresAuth: true },
  },
  {
    path: '/privacy-policy',
    name: 'PrivacyPolicy',
    component: PrivacyPolicy,
  },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

router.beforeEach(async (to, from, next) => {
  const authStore = useAuthStore()

  if (authStore.token && !authStore.user && !authStore.loadingUser) {
    try {
      await authStore.loadUser()
    } catch (error) {
      if (to.meta.requiresAuth) {
        next('/login')
        return
      }
    }
  }

  if (authStore.user?.is_banned) {
    await authStore.logout()
    next('/login')
    return
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    next('/login')
  } else if (to.meta.adminOnly && !authStore.hasRole('admin')) {
    next('/profile')
  } else if (to.meta.moderatorOnly && !authStore.hasRole('moderator')) {
    next(authStore.hasRole('admin') ? '/admin' : '/profile')
  } else if ((to.name === 'Login' || to.name === 'Register') && authStore.isAuthenticated) {
    next(
      authStore.hasRole('admin')
        ? '/admin'
        : authStore.hasRole('moderator')
        ? '/dashboard'
        : '/profile'
    )
  } else if (to.name === 'Dashboard' && authStore.hasRole('admin')) {
    next('/admin')
  } else {
    next()
  }
})

export default router
