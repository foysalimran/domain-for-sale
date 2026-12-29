import { Component } from "react";
import { AlertTriangle, RotateCcw } from "lucide-react";

import { Button } from "@/components/ui/button";
import { __ } from "@/lib/i18n";

/**
 * App-level error boundary.
 *
 * A throw inside any routed page (e.g. a single field renderer) would otherwise
 * unmount the entire React tree and leave a blank white screen. This catches it,
 * keeps the rest of the admin usable, and shows the error so the issue is
 * actionable instead of invisible.
 */
export default class ErrorBoundary extends Component {
  constructor(props) {
    super(props);
    this.state = { error: null };
  }

  static getDerivedStateFromError(error) {
    return { error };
  }

  componentDidCatch(error, info) {
    // Surface the component stack in the console for debugging.
    console.error("Domain For Sale admin error:", error, info?.componentStack);
  }

  handleReset = () => this.setState({ error: null });

  render() {
    if (!this.state.error) return this.props.children;

    return (
      <div className="mx-auto max-w-2xl px-4 py-12 sm:px-6">
        <div className="rounded-lg border border-destructive/30 bg-destructive/5 p-6 text-center">
          <AlertTriangle className="mx-auto size-8 text-destructive" />
          <h2 className="mt-3 text-lg font-semibold text-foreground">
            {__("Something went wrong rendering this screen.", "domain-for-sale")}
          </h2>
          <p className="mt-2 text-sm text-muted-foreground">
            {__(
              "An unexpected error occurred. Try reloading; if it persists, please contact support.",
              "domain-for-sale",
            )}
          </p>
          {this.state.error?.message && (
            <pre className="mt-4 max-h-40 overflow-auto whitespace-pre-wrap rounded bg-muted p-3 text-left text-xs text-muted-foreground">
              {String(this.state.error.message)}
            </pre>
          )}
          <div className="mt-5 flex justify-center gap-2">
            <Button onClick={this.handleReset} variant="outline" size="sm">
              <RotateCcw className="size-4" />
              {__("Try again", "domain-for-sale")}
            </Button>
            <Button onClick={() => window.location.reload()} size="sm">
              {__("Reload", "domain-for-sale")}
            </Button>
          </div>
        </div>
      </div>
    );
  }
}
