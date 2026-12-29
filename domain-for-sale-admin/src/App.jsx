import { ThemeProvider } from "@/components/theme-provider";
import { Toaster } from "@/components/ui/toaster";
import { isPro } from "@/lib/pro";
import { memo } from "react";
import { HashRouter, Route, Routes } from "react-router-dom";
import "./App.css";
import Layout from "./components/Layout";
import AppLayout from "./components/layout/AppLayout";
import AdminMenuScrollFix from "./components/layout/AdminMenuScrollFix";
import ProUpgrade from "./pages/ProUpgrade";
import { ROUTES } from "./routes";

const RESOLVED_ROUTES = ROUTES.map((route) =>
  route.pro && !isPro() ? { ...route, Component: ProUpgrade } : route,
);

function AppRoutes() {
  return (
    <ThemeProvider defaultTheme="light" storageKey="dfs-theme">
    <Routes>
      <Route
        element={
          <Layout>
            <AppLayout />
          </Layout>
        }
      >
        {RESOLVED_ROUTES.map((route) => (
          <Route key={route.path} path={route.path} element={<route.Component />} />
        ))}
      </Route>
    </Routes>
    </ThemeProvider>
  );
}

const MemoRoutes = memo(AppRoutes);

function App() {
  return (
    <HashRouter>
      <AdminMenuScrollFix />
      <MemoRoutes />
      <Toaster />
    </HashRouter>
  );
}

export default App;
