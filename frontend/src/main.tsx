import { createRoot } from 'react-dom/client';
import { createHashRouter, Link, RouterProvider, useRouteError } from 'react-router-dom';
import { SessionProvider } from './session';
import { Layout } from './components/Layout';
import { Login, ApplyLink, Logout } from './pages/AuthPages';
import { Dashboard } from './pages/Dashboard';
import { EditorRoute } from './pages/Editor';
import './styles.css';
import { Users, Profile } from './pages/Users';

function RouteError() { useRouteError(); return <main className="center-screen"><h1>Unable to open this page</h1><p>Reload the page to try again.</p><a className="btn primary" href="/sandbox/m17/">Back to applications</a></main>; }
// Hash routes: the sandbox serves static files only (no SPA rewrite).
const router = createHashRouter([{ element: <SessionProvider><Layout /></SessionProvider>, errorElement: <RouteError />, children: [
  { index: true, element: <Dashboard /> }, { path: 'users', element: <Users /> }, { path: 'profile', element: <Profile /> }, { path: 'login', element: <Login /> }, { path: 'apply/:token', element: <ApplyLink /> },
  { path: 'logout', element: <Logout /> }, { path: 'applications/:id', element: <EditorRoute /> },
  { path: '*', element: <main className="page"><h1>Page not found</h1><Link to="/">Back to applications</Link></main> },
] }]);
createRoot(document.getElementById('root')!).render(<RouterProvider router={router} />);
