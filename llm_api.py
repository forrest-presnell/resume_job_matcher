from flask import Flask, jsonify, request


class SentenceTransformerAdapter:
    """Wraps SentenceTransformer so the model can be injected or mocked in tests."""

    def __init__(self, model_name: str = "all-MiniLM-L6-v2"):
        from sentence_transformers import SentenceTransformer

        self._model = SentenceTransformer(model_name)

    def encode(self, texts: list[str]) -> list[list[float]]:
        embeddings = self._model.encode(texts)
        return [emb.tolist() for emb in embeddings]


def create_app(embedding_model=None) -> Flask:
    """Application factory supporting Dependency Inversion for unit testing."""
    app = Flask(__name__)
    model = embedding_model

    def get_model():
        nonlocal model
        if model is None:
            model = SentenceTransformerAdapter("all-MiniLM-L6-v2")
        return model

    @app.route("/health", methods=["GET"])
    def health():
        return jsonify({"status": "ok"}), 200

    @app.route("/embed", methods=["POST"])
    def embed():
        data = request.get_json(silent=True) or {}
        texts = data.get("texts", [])
        if not isinstance(texts, list) or len(texts) == 0:
            return jsonify({"error": "No texts provided"}), 400

        embeddings = get_model().encode(texts)
        return jsonify({"embeddings": embeddings}), 200

    return app


if __name__ == "__main__":
    application = create_app(SentenceTransformerAdapter("all-MiniLM-L6-v2"))
    application.run(host="0.0.0.0", port=5000)
