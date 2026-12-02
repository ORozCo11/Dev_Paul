import './PaginationControls.css';

export default function PaginationControls({ page, setPage, pageSize, setPageSize, pageSizeOptions = [10, 25, 50, 100], totalPages, showPageSize = true }) {
  if (totalPages <= 1) return null;
  return (
    <nav className="table-pagination" aria-label="Pagination">
      <div className="table-pagination-pages">
        <button type="button" className="pagination-arrow" disabled={page <= 1} onClick={() => setPage((p) => p - 1)} aria-label="Previous page">‹</button>
        <span className="pagination-status" aria-live="polite">Page {page} of {totalPages}</span>
        <button type="button" className="pagination-arrow" disabled={page >= totalPages} onClick={() => setPage((p) => p + 1)} aria-label="Next page">›</button>
      </div>
      {showPageSize && <div className="table-pagination-size">
        <span className="muted">Page size:</span>
        {pageSizeOptions.map((n) => (
          <button key={n} type="button" className={`pagination-page${n === pageSize ? ' active' : ''}`} aria-label={`Show ${n} per page`} aria-pressed={n === pageSize} onClick={() => setPageSize(n)}>{n}</button>
        ))}
      </div>}
    </nav>
  );
}
