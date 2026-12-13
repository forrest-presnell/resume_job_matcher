import sys
from pathlib import Path

# Ensure project root is importable when running pytest
sys.path.insert(0, str(Path(__file__).resolve().parents[2]))

from llm_api import create_app


class MockEmbeddingModel:
    """Fake embedding model returning deterministic 3-dim vectors without loading PyTorch."""

    def __init__(self):
        self.calls = []

    def encode(self, texts: list[str]) -> list[list[float]]:
        self.calls.append(texts)
        return [[float(len(t)), 0.5, 1.0] for t in texts]


def test_health_endpoint_returns_ok():
    app = create_app(embedding_model=MockEmbeddingModel())
    client = app.test_client()

    response = client.get("/health")
    assert response.status_code == 200
    assert response.get_json() == {"status": "ok"}


def test_embed_single_text_returns_vector():
    mock_model = MockEmbeddingModel()
    app = create_app(embedding_model=mock_model)
    client = app.test_client()

    response = client.post("/embed", json={"texts": ["PHP developer"]})
    assert response.status_code == 200
    payload = response.get_json()
    assert payload == {"embeddings": [[13.0, 0.5, 1.0]]}
    assert mock_model.calls == [["PHP developer"]]


def test_embed_multiple_texts_returns_matching_count():
    mock_model = MockEmbeddingModel()
    app = create_app(embedding_model=mock_model)
    client = app.test_client()

    response = client.post("/embed", json={"texts": ["resume", "job posting"]})
    assert response.status_code == 200
    payload = response.get_json()
    assert len(payload["embeddings"]) == 2
    assert payload["embeddings"][0] == [6.0, 0.5, 1.0]
    assert payload["embeddings"][1] == [11.0, 0.5, 1.0]


def test_embed_empty_texts_returns_400():
    app = create_app(embedding_model=MockEmbeddingModel())
    client = app.test_client()

    response = client.post("/embed", json={"texts": []})
    assert response.status_code == 400
    assert "error" in response.get_json()


def test_embed_missing_payload_returns_400():
    app = create_app(embedding_model=MockEmbeddingModel())
    client = app.test_client()

    response = client.post("/embed", json={})
    assert response.status_code == 400
    assert "error" in response.get_json()
