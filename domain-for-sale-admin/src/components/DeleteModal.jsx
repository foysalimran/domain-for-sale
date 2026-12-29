import { Trash2 } from "lucide-react";

import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";

const DeleteModal = ({
  setOffers,
  setShowModal,
  shoModal,
  setNotice,
  setSelectedOffers,
  dfsStrings,
}) => {
  const { restUrl, nonce } = window.domainForSaleOffers || {};
  const open = shoModal !== null && shoModal !== undefined && shoModal !== false;

  const handleDelete = async () => {
    try {
      const ids = Array.isArray(shoModal) ? shoModal : [shoModal];
      await Promise.all(
        ids.map(async (id) => {
          const res = await fetch(`${restUrl}/offers/${id}`, {
            method: "DELETE",
            headers: {
              "Content-Type": "application/json",
              "X-WP-Nonce": nonce,
            },
          });
          if (!res.ok)
            throw new Error(`${dfsStrings.failed_to_delete_offer} ${id}`);

          // ✅ Clear resend state
          localStorage.removeItem(`offer-resend-${id}`);
        })
      );

      setOffers((prev) => prev.filter((offer) => !ids.includes(offer.id)));
      setShowModal(null);
      setSelectedOffers([]);
      setNotice(`${dfsStrings.offers_deleted_successful}`);
      setTimeout(() => setNotice(""), 3000);
    } catch (err) {
      console.error(err);
      setNotice(`${dfsStrings.delete_failed}`);
      setTimeout(() => setNotice(""), 3000);
    }
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(o) => {
        if (!o) setShowModal(null);
      }}
    >
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <div className="mx-auto mb-2 flex size-12 items-center justify-center rounded-full bg-destructive/10 text-destructive">
            <Trash2 className="size-6" />
          </div>
          <DialogTitle className="text-center">
            {dfsStrings.delete_offer}
          </DialogTitle>
          <DialogDescription className="text-center">
            {dfsStrings.are_you_sure_you_want_to_delete_this_offer}?
          </DialogDescription>
        </DialogHeader>
        <DialogFooter className="sm:justify-center">
          <Button variant="outline" onClick={() => setShowModal(null)}>
            {dfsStrings.cancel}
          </Button>
          <Button variant="destructive" onClick={handleDelete}>
            {dfsStrings.yes_delete}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
};

export default DeleteModal;
