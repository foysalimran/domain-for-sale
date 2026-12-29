import { memo } from "react";
import { Outlet, useLocation } from "react-router-dom";

import AppHeader from "./AppHeader";
import ErrorBoundary from "@/components/ErrorBoundary";
import SignupCard from "@/components/SignupCard";

function AppLayoutContent() {
  // Re-mount the boundary per route so navigating away from a failed screen
  // clears the error instead of staying stuck on it.
  const location = useLocation();
  return (
    <div className="flex min-w-0 flex-1 flex-col bg-[#f3f5f9] dark:bg-background">
      <AppHeader />
      <main className="flex-1 overflow-x-clip">
        <SignupCard />
        <ErrorBoundary key={location.pathname}>
          <Outlet />
        </ErrorBoundary>
      </main>
    </div>
  );
}

export default memo(AppLayoutContent);
